<?php

namespace App\Jobs;

use App\Enums\StatusEnum;
use App\Models\AcademicContext;
use App\Models\AcademicYear;
use App\Models\ActionLog;
use App\Models\Activity;
use App\Models\School;
use App\Models\StaffClassSubject;
use App\Models\Student;
use App\Models\User;
use App\Services\AcademicYearActivationService;
use App\Services\AcademicYearStudentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class UpdateAcademicYearJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600;

    public $failOnTimeout = true;

    // Class defaults also support jobs serialized before activation was automatic.
    public bool $activateYear = false;

    public ?int $sourceYearId = null;

    public function __construct(
        public User $user,
        public int $schoolId,
        public int $academicYearId,
        bool $activateYear = false,
        ?int $sourceYearId = null,
    ) {
        $this->activateYear = $activateYear;
        $this->sourceYearId = $sourceYearId;
    }

    public function handle(AcademicYearStudentService $studentYearService): void
    {
        DB::transaction(function () use ($studentYearService) {

            $userSchoolId = $this->schoolId;
            if (! $this->user->staff?->schools()->where('schools.id', $userSchoolId)->exists()) {
                throw new \RuntimeException('The user is not assigned to the requested school.');
            }

            if ($this->activateYear) {
                School::whereKey($userSchoolId)->lockForUpdate()->firstOrFail();
            }

            // Pin the queued work to the requested year; never substitute another active year.
            $newYear = AcademicYear::query()
                ->whereKey($this->academicYearId)
                ->when(! $this->activateYear, fn ($query) => $query->where('status_id', StatusEnum::ACTIVE->value))
                ->where('school_id', $userSchoolId)
                ->lockForUpdate()->firstOrFail();
            if ($this->activateYear) {
                if ($newYear->rollover_status === 'completed') {
                    return; // A delivered-again job must not activate or promote twice.
                }
                if ((int) $newYear->status_id !== StatusEnum::INACTIVE->value
                    || ! in_array($newYear->rollover_status, ['pending', 'failed'], true)) {
                    throw new \RuntimeException('No pending activation request exists for this year.');
                }
            }
            $previousSort = $newYear->sort - 1;
            $previousYear = AcademicYear::query()
                ->where('sort', $previousSort)
                ->where('school_id', $userSchoolId)
                ->lockForUpdate()->first();

            if (! $previousYear) {
                throw new \RuntimeException('Previous academic year not found.');
            }

            if ($this->activateYear && ($previousYear->id !== $this->sourceYearId
                || (int) $previousYear->status_id !== StatusEnum::ACTIVE->value || $previousYear->is_locked)) {
                throw new \RuntimeException('The activation source year changed; request activation again after reviewing the school.');
            }

            if (! $this->activateYear && $previousYear->status_id == StatusEnum::ACTIVE->value) {
                throw new \RuntimeException('Deactivate the previous academic year before rollover.');
            }
            if ($newYear->is_locked) {
                throw new \RuntimeException('The target academic year is locked.');
            }

            // Step 1: Clone Academic Contexts to new year
            $oldContexts = AcademicContext::query()
                ->where('academic_year_id', $previousYear->id)
                ->where('school_id', $userSchoolId)
                ->when(config("academic_year.schools.{$userSchoolId}.exclude_retired_contexts", false), fn ($query) => \App\Helpers\AcademicContextAvailability::apply($query))
                ->get();

            $contextMap = [];
            $configuredClasses = AcademicContext::query()
                ->where('school_id', $userSchoolId)
                ->where('academic_year_id', $newYear->id)
                ->whereNotNull('section_id')->whereNotNull('subject_id')
                ->get()->map(fn ($context) => $context->department_id.'-'.$context->school_class_id)
                ->unique();

            foreach ($oldContexts as $context) {
                $attributes = $context->only([
                    'school_id', 'department_id', 'semester_id',
                    'school_class_id', 'section_id', 'subject_id',
                ]);
                $attributes['academic_year_id'] = $newYear->id;
                // Keep explicitly prepared new-year subjects authoritative.
                if ($context->subject_id && $configuredClasses->contains($context->department_id.'-'.$context->school_class_id)) {
                    $newContext = AcademicContext::where($attributes)->first();
                    if (! $newContext) {
                        continue;
                    }
                } else {
                    // The target year is locked for this transaction; avoid per-row savepoints.
                    $newContext = AcademicContext::where($attributes)->first() ?? AcademicContext::create($attributes);
                }

                $key = $context->school_id.'-'.$context->department_id.'-'.$context->semester_id.'-'.
                    $context->school_class_id.'-'.$context->section_id.'-'.$context->subject_id;
                $contextMap[$key] = $newContext->id;
            }

            // Step 2: Copy Activities to new year with new academic_context_id
            $activities = Activity::with('academicContext')
                ->whereHas(
                    'academicContext',
                    fn ($q) => $q->where('academic_year_id', $previousYear->id)
                        ->where('school_id', $userSchoolId)
                )
                ->get();

            foreach ($activities as $activity) {
                $ctx = $activity->academicContext;
                $key = $ctx->school_id.'-'.$ctx->department_id.'-'.$ctx->semester_id.'-'.
                    $ctx->school_class_id.'-'.$ctx->section_id.'-'.$ctx->subject_id;

                if (! isset($contextMap[$key])) {
                    continue;
                }

                $attributes = $activity->only($activity->getFillable());
                $attributes['academic_context_id'] = $contextMap[$key];
                if (! Activity::where($attributes)->exists()) {
                    Activity::create($attributes);
                }
            }

            // Enroll and charge every student; an error rolls back the entire job.
            $students = Student::query()
                ->where('school_id', $userSchoolId)
                ->orderBy('id')->get();
            foreach ($students as $student) {
                $studentYearService->enroll($student, $previousYear, $newYear, $this->user->id);
            }

            // Preserve each staff member's actual subject assignments in the new year.
            $assignments = StaffClassSubject::query()
                ->with('academicContext')
                ->whereHas('academicContext', fn ($query) => $query
                    ->where('school_id', $userSchoolId)
                    ->where('academic_year_id', $previousYear->id))
                ->get();
            foreach ($assignments as $assignment) {
                $context = $assignment->academicContext;
                $key = $context->school_id.'-'.$context->department_id.'-'.$context->semester_id.'-'.
                    $context->school_class_id.'-'.$context->section_id.'-'.$context->subject_id;
                if (! isset($contextMap[$key])) {
                    continue;
                }
                $attributes = [
                    'staff_id' => $assignment->staff_id,
                    'academic_context_id' => $contextMap[$key],
                ];
                if (! StaffClassSubject::where($attributes)->exists()) {
                    StaffClassSubject::create($attributes + ['added_by' => $this->user->id]);
                }
            }

            if ($this->activateYear) {
                app(AcademicYearActivationService::class)->activate($newYear);
                $newYear->rollover_status = 'completed';
                $newYear->save();
            }

            // Commit the rollover and its historical lock together. Retries never unlock history.
            if (! $previousYear->is_locked) {
                $previousYear->is_locked = true;
                $previousYear->save();
                ActionLog::create([
                    'user_id' => $this->user->id,
                    'added_by' => $this->user->id,
                    'action' => 'academic_year_locked',
                    'note' => 'Automatically locked after successful academic year rollover.',
                    'old_data' => ['academic_year_id' => $previousYear->id, 'is_locked' => false],
                    'new_data' => ['academic_year_id' => $previousYear->id, 'is_locked' => true],
                ]);
            }
        });
    }

    public function failed(?\Throwable $exception): void
    {
        if ($this->activateYear) {
            AcademicYear::whereKey($this->academicYearId)->where('school_id', $this->schoolId)
                ->where('status_id', StatusEnum::INACTIVE->value)->where('rollover_status', 'pending')
                ->update(['rollover_status' => 'failed']);
        }
    }
}
