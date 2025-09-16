<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Activity;
use App\Enums\StatusEnum;
use App\Models\Department;
use App\Models\SchoolClass;
use App\Models\AcademicYear;
use Illuminate\Bus\Queueable;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Services\StudentService;
use App\Models\StaffClassSubject;
use Illuminate\Support\Facades\DB;
use App\Models\StudentClassSubject;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class UpdateAcademicYearJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public User $user)
    {
    }
    public function handle(StudentService $studentService): void
    {
        DB::transaction(function () use ($studentService) {

            [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($this->user);
            $newYear = AcademicYear::query()
                ->where('status_id', StatusEnum::ACTIVE->value)
                ->where('school_id', $userSchoolId)
                ->firstOrFail();
            $previousSort = $newYear->sort - 1;
            $previousYear = AcademicYear::query()
                ->where('sort', $previousSort)
                ->where('school_id', $userSchoolId)
                ->first();

            if (!$previousYear) return;

            // Step 1: Clone Academic Contexts to new year
            $oldContexts = AcademicContext::query()
                ->where('academic_year_id', $previousYear->id)
                ->where('school_id', $userSchoolId)
                ->get();

            $contextMap = [];
            $newContextMap = [];

            foreach ($oldContexts as $context) {
                $newContext = $context->replicate();
                $newContext->academic_year_id = $newYear->id;
                $newContext->save();

                $key = $context->school_id . '-' . $context->department_id . '-' . $context->semester_id . '-' .
                    $context->school_class_id . '-' . $context->section_id . '-' . $context->subject_id;
                $contextMap[$key] = $newContext->id;

                $newKey = $newContext->school_id . '-' . $newContext->department_id . '-' . $newContext->semester_id . '-' .
                    $newContext->school_class_id . '-' . $newContext->section_id . '-' . $newContext->subject_id;

                $newContextMap[$newKey] = $newContext->id;
            }

            // Step 2: Copy Activities to new year with new academic_context_id
            $activities = Activity::with('academicContext')
                ->whereHas(
                    'academicContext',
                    fn($q) =>
                    $q->where('academic_year_id', $previousYear->id)
                        ->where('school_id', $userSchoolId)
                )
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
            $students = Student::query()
                ->with(['department', 'schoolClass'])
                ->where('school_id', $userSchoolId)
                ->get();

            $studentNextClassMap = [];

            $groupedByClass = $students->groupBy(function ($student) use ($userSchoolId, $studentService, &$studentNextClassMap) {
                $results = $studentService->calculateStudentSubjectsMark($student->id, ['semester_id' => null]);
                $passed = collect($results['subjects'] ?? [])->every(fn($s) => $s['status'] === 'Passed');

                $nextClassId = $student->current_school_class_id;
                if ($passed && $student->schoolClass) {
                    $nextClassId = SchoolClass::query()
                        ->where('school_id', $userSchoolId)
                        ->where('sort', $student->schoolClass->sort + 1)
                        ->value('id') ?? $student->current_school_class_id;
                    $student->update(['current_school_class_id' => $nextClassId]);
                }

                $studentNextClassMap[$student->id] = $nextClassId;

                return $nextClassId;
            });

            foreach ($groupedByClass as $classId => $studentsInClass) {
                // $sectionIds = AcademicContext::where('academic_year_id', $newYear->id)
                //     ->where('school_class_id', $classId)
                //     ->pluck('section_id')
                //     ->unique()
                //     ->values();

                $sectionIds = collect($newContextMap)
                    ->filter(function ($ctxId, $key) use ($classId) {
                        $parts = explode('-', $key);
                        return isset($parts[3]) && (int) $parts[3] === (int) $classId;
                    })
                    ->map(function ($_, $key) {
                        $parts = explode('-', $key);
                        return $parts[4] ?? null; // section_id is the 5th part (index 4)
                    })
                    ->filter()
                    ->unique()
                    ->values();

                $studentChunks = $studentsInClass->chunk(ceil($studentsInClass->count() / max($sectionIds->count(), 1)));

                foreach ($studentChunks as $index => $chunk) {
                    $sectionCount = $sectionIds->count();

                    if ($sectionCount === 0) {
                        continue; // or handle it with logging or fallback logic
                    }

                    $sectionId = $sectionIds[$index % $sectionCount] ?? null;


                    foreach ($chunk as $student) {

                        if (!isset($studentNextClassMap[$student->id])) {
                            Log::warning("Student ID {$student->id} not found in next class map. Skipping.");
                            continue;
                        }

                        // $newContexts = AcademicContext::where('academic_year_id', $newYear->id)
                        //     ->where('department_id', $student->department_id)
                        //     ->where('school_id', $student->school_id)
                        //     ->where('school_class_id', $studentNextClassMap[$student->id])
                        //     ->where('section_id', $sectionId)
                        //     ->pluck('id');

                        $matchingContextIds = collect($newContextMap)
                            ->filter(function ($ctxId, $key) use ($student, $sectionId, $studentNextClassMap) {
                                $parts = explode('-', $key);
                                return isset($parts[0], $parts[1], $parts[3], $parts[4]) &&
                                    (int)$parts[0] === (int)$student->school_id &&
                                    (int)$parts[1] === (int)$student->department_id &&
                                    (int)$parts[3] === (int)$studentNextClassMap[$student->id] &&
                                    (int)$parts[4] === (int)$sectionId;
                            })
                            ->values();

                        $newContexts = $matchingContextIds;


                        $insertData = $newContexts->map(fn($ctxId) => [
                            'student_id' => $student->id,
                            'academic_context_id' => $ctxId,
                            'added_by' => 1,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        StudentClassSubject::insert($insertData->toArray());
                    }
                }
            }

            // Step 4: Insert staff class subjects
            $staff = Staff::query()
                ->excludeSuperAdmin()
                ->with(['departments', 'schools'])
                ->whereHas('schools', function ($q) use ($userSchoolId) {
                    $q->where('school_id', $userSchoolId);
                })
                ->whereHas('classSubjects', function ($query) use ($userSchoolId) {
                    $query->whereHas('academicContext', function ($q) use ($userSchoolId) {
                        $q->where('school_id', $userSchoolId);
                    });
                })
                ->get();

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
