<?php

namespace App\Jobs;

use App\Models\Student;
use App\Models\Activity;
use App\Enums\StatusEnum;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\AcademicYear;
use Illuminate\Bus\Queueable;
use App\Models\AcademicContext;
use App\Models\Staff;
use App\Services\StudentService;
use Illuminate\Support\Facades\DB;
use App\Models\StudentClassSubject;
use App\Models\StaffClassSubject;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class UpdateAcademicYearJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(StudentService $studentService): void
    {
        DB::transaction(function () use ($studentService) {
            $newYear = AcademicYear::where('status_id', StatusEnum::ACTIVE->value)->firstOrFail();
            $previousSort = $newYear->sort - 1;
            $previousYear = AcademicYear::where('sort', $previousSort)->first();

            if (!$previousYear) return;

            // Step 1: Clone Academic Contexts to new year
            $oldContexts = AcademicContext::where('academic_year_id', $previousYear->id)->get();

            $contextMap = [];

            foreach ($oldContexts as $context) {
                $newContext = $context->replicate();
                $newContext->academic_year_id = $newYear->id;
                $newContext->save();

                $key = $context->school_id . '-' . $context->department_id . '-' . $context->semester_id . '-' .
                    $context->school_class_id . '-' . $context->section_id . '-' . $context->subject_id;
                $contextMap[$key] = $newContext->id;
            }

            // Step 2: Copy Activities to new year with new academic_context_id
            $activities = Activity::with('academicContext')
                ->whereHas('academicContext', fn($q) => $q->where('academic_year_id', $previousYear->id))
                ->get();

            foreach ($activities as $activity) {
                $ctx = $activity->academicContext;
                $key = $ctx->school_id . '-' . $ctx->department_id . '-' . $ctx->semester_id . '-' .
                    $ctx->school_class_id . '-' . $ctx->section_id . '-' . $ctx->subject_id;

                if (!isset($contextMap[$key])) continue;

                $newActivity = $activity->replicate();
                $newActivity->academic_context_id = $contextMap[$key];
                $newActivity->save();
            }

            // Step 3: Update students and insert new StudentClassSubjects
            $students = Student::with(['department', 'schoolClass'])->get();

            foreach ($students as $student) {
                $filters = ['semester_id' => null];
                $results = $studentService->calculateStudentSubjectsMark($student->id, $filters);

                $allPassed = collect($results['subjects'] ?? [])->every(fn($subject) => $subject['status'] === 'Passed');

                $nextClassId = $student->current_school_class_id;
                if ($allPassed && $student->schoolClass) {
                    $nextClassId = SchoolClass::where('sort', $student->schoolClass->sort + 1)->value('id') ?? $nextClassId;
                    $student->update(['current_school_class_id' => $nextClassId]);
                }

                $newContexts = AcademicContext::where('academic_year_id', $newYear->id)
                    ->where('department_id', $student->department_id)
                    ->where('school_id', $student->school_id)
                    ->where('school_class_id', $nextClassId)
                    ->pluck('id');

                $insertStudentData = $newContexts->map(fn($ctxId) => [
                    'student_id' => $student->id,
                    'academic_context_id' => $ctxId,
                    'added_by' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                StudentClassSubject::insert($insertStudentData->toArray());
            }

            // Step 4: Insert staff class subjects
            $staff = Staff::with(['departments', 'schools'])->get();

            foreach ($staff as $s) {
                $departmentIds = $s->departments->pluck('department_id')->toArray();
                $schoolIds = $s->schools->pluck('school_id')->toArray();

                $newContexts = AcademicContext::where('academic_year_id', $newYear->id)
                    ->whereIn('department_id', $departmentIds)
                    ->whereIn('school_id', $schoolIds)
                    ->pluck('id');

                $insertStaffData = $newContexts->map(fn($ctxId) => [
                    'staff_id' => $s->id,
                    'academic_context_id' => $ctxId,
                    'added_by' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                StaffClassSubject::insert($insertStaffData->toArray());
            }
        });
    }
}
