<?php

namespace App\Services;

use App\Models\School;
use App\Models\Student;
use App\Enums\FeeTypeEnum;
use App\Enums\SchoolTypeEnum;
use App\Models\AcademicContext;
use App\Models\StudentActivity;
use App\Models\StudentClassSubject;
use App\Models\StudentFeeTransaction;
use App\Models\StaffClassSubject;
use App\Models\Activity;
use Illuminate\Validation\ValidationException;

class StudentService
{

    public function assignStudentsToClasses(array $students, array $filters, int $addedBy): void
    {
        $studentIds = collect($students)->pluck('student_id')->toArray();

        $allStudents = Student::query()
            ->with('department')
            ->whereIn('id', $studentIds)
            ->get()
            ->keyBy('id');

        foreach ($students as $studentData) {
            $studentId = $studentData['student_id'];
            $schoolClassId = $studentData['school_class_id'];
            $sectionId = $studentData['section_id'];

            $student = $allStudents->get($studentId);
            $departmentId = $student->department_id;
            $schoolId = $student->department?->school_id;
            $academicYearId = $student->department?->academic_year_id;

            if (!$schoolId || !$academicYearId || !$departmentId) {
                throw ValidationException::withMessages([
                    'context' => "Missing academic year or school for student ID: $studentId"
                ]);
            }

            // Find existing context where class and section are null (base template)
            $baseContext = AcademicContext::where('school_id', $schoolId)
                ->where('academic_year_id', $academicYearId)
                ->where('department_id', $departmentId)
                ->whereNull('school_class_id')
                ->whereNull('section_id')
                ->first();

            if ($baseContext) {
                // Use the base and update it
                $baseContext->update([
                    'school_class_id' => $schoolClassId,
                    'section_id' => $sectionId,
                ]);

                $academicContext = $baseContext;
            } else {
                // Check if an identical context already exists
                $existingContext = AcademicContext::where('school_id', $schoolId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('department_id', $departmentId)
                    ->where('school_class_id', $schoolClassId)
                    ->where('section_id', $sectionId)
                    ->first();

                if ($existingContext) {
                    $academicContext = $existingContext;
                } else {
                    // Create a new context for this specific class/section
                    $academicContext = AcademicContext::create([
                        'school_id' => $schoolId,
                        'academic_year_id' => $academicYearId,
                        'department_id' => $departmentId,
                        'school_class_id' => $schoolClassId,
                        'section_id' => $sectionId,
                    ]);
                }
            }

            if ($student->current_section_id != $sectionId) {
                $student->update([
                    'current_section_id' => $sectionId
                ]);
            }

            StudentClassSubject::updateOrCreate(
                [
                    'student_id' => $studentId,
                    'academic_context_id' => $academicContext->id,
                ],
                [
                    'added_by' => $addedBy,
                ]
            );
        }
    }


    public function assignStudentsToSubjects(array $students, array $filters, int $addedBy): void
    {
        $semesterId = $filters['semester_id'];

        foreach ($students as $studentData) {
            $studentId = $studentData['student_id'];
            $subjectIds = $studentData['subject_ids'];

            $student = Student::with('department')->find($studentId);
            $departmentId = $student->department_id;
            $schoolId = $student->department?->school_id;
            $academicYearId = $student->department?->academic_year_id;

            if (!$schoolId || !$academicYearId || !$departmentId || !$semesterId) {
                throw ValidationException::withMessages([
                    'context' => "Missing academic context data for student ID: $studentId"
                ]);
            }

            $existingAcademicContextIds = AcademicContext::where('school_id', $schoolId)
                ->where('academic_year_id', $academicYearId)
                ->where('department_id', $departmentId)
                ->where('school_class_id', $student->current_school_class_id)
                ->where('section_id', $student->current_section_id)
                ->where('semester_id', $semesterId)
                ->pluck('id');

            StudentClassSubject::query()
                ->where('student_id', $student->id)
                ->whereIn('academic_context_id', $existingAcademicContextIds)
                ->delete();

            foreach ($subjectIds as $subjectId) {
                // Step 1: Check for a base context (without subject_id)
                $baseContext = AcademicContext::where('school_id', $schoolId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('department_id', $departmentId)
                    ->where('school_class_id', $student->current_school_class_id)
                    ->where('section_id', $student->current_section_id)
                    ->whereNull('subject_id')
                    //->whereNull('semester_id')
                    ->first();

                if ($baseContext) {
                    $baseContext->update([
                        'semester_id' => $semesterId,
                        'subject_id' => $subjectId,
                    ]);
                    $academicContext = $baseContext;
                } else {
                    // Step 2: Check if exact context already exists
                    $existingContext = AcademicContext::where('school_id', $schoolId)
                        ->where('academic_year_id', $academicYearId)
                        ->where('department_id', $departmentId)
                        ->where('semester_id', $semesterId)
                        ->where('subject_id', $subjectId)
                        ->where('school_class_id', $student->current_school_class_id)
                        ->where('section_id', $student->current_section_id)
                        ->first();

                    if ($existingContext) {
                        $academicContext = $existingContext;
                    } else {
                        // Step 3: Create new academic context
                        $academicContext = AcademicContext::create([
                            'school_id' => $schoolId,
                            'academic_year_id' => $academicYearId,
                            'department_id' => $departmentId,
                            'semester_id' => $semesterId,
                            'subject_id' => $subjectId,
                            'school_class_id' => $student->current_school_class_id,
                            'section_id' => $student->current_section_id,
                        ]);
                    }
                }

                StudentClassSubject::updateOrCreate(
                    [
                        'student_id' => $studentId,
                        'academic_context_id' => $academicContext->id,
                    ],
                    [
                        'added_by' => $addedBy,
                    ]
                );
            }
        }
    }

    public function calculateStudentSubjectsMark(int $studentId, array $filters)
    {
        $student = Student::with([
            'schoolClass:id,name',
            'section:id,name',
            'school:id,name',
            'department:id,academic_year_id,name',
            'classSubjects.academicContext.subject:id,name,credit',
        ])->findOrFail($studentId);

        $departmentId = $student->department_id;
        $schoolId = $student->school_id;
        $academicYearId = !empty($filters['academic_year_id']) ? $filters['academic_year_id'] : $student->department?->academic_year_id;
        $currentSchoolClassId = $student->current_school_class_id;
        $currentSectionId = $student->current_section_id;

        // Get subject IDs from academic context
        $subjects = $student->classSubjects
            ->pluck('academicContext.subject')
            ->filter()
            ->unique('id')
            ->values();

        $subjectIds = $subjects->pluck('id');

        $schoolTypeId = School::where('id', $schoolId)->value('school_type_id');
        $isBologna = $schoolTypeId === SchoolTypeEnum::BOLOGNA->value;

        // Fetch student activities matching filters
        $activities = StudentActivity::query()
            ->with([
                'activity:id,name,mark,is_main_mark,academic_context_id',
                'subject:id,name',
                'activity.academicContext',
                'activity.academicContext.semester:id,name,is_second_trial'
            ])
            ->where('student_id', $student->id)
            ->where('school_class_id', $currentSchoolClassId)
            ->whereIn('subject_id', $subjectIds)
            ->whereHas('activity', function ($q) {
                $q->where('is_hidden', 0);
            })
            ->when($departmentId, fn($q) => $q->whereHas(
                'activity.academicContext',
                fn($q) =>
                $q->where('department_id', $departmentId)
                    ->where('school_id', $schoolId)
                    ->where('academic_year_id', $academicYearId)
                    // ->where('school_class_id', $currentSchoolClassId)
                    //->where('section_id', $currentSectionId)
                    // ->whereIn('subject_id', $subjectIds)
                    ->when(
                        !empty($filters['semester_id']),
                        fn($q) =>
                        $q->where('semester_id', $filters['semester_id'])
                    )
            ))
            // ->when(
            //     !empty($filters['semester_id']),
            //     fn($q) =>
            //     $q->whereHas(
            //         'activity.academicContext',
            //         fn($q) =>
            //         $q->where('semester_id', $filters['semester_id'])
            //     )
            // )
            ->get();

        $result = [];
        $totalCredit = 0;
        $earnedCredit = 0;

        foreach ($subjects as $subject) {
            $subjectActivities = $activities->where('subject_id', $subject->id);

            // If there are no activities for this subject, skip it entirely!
            if ($subjectActivities->isEmpty()) {
                continue;
            }

            $subjectCredit = $subject->credit ?? 0;

            if ($isBologna) {

                if (empty($filters['semester_id'])) {
                    // Group by semester ID and calculate average over semesters
                    $groupedBySemester = $subjectActivities
                        ->groupBy(fn($activity) => $activity->activity?->academicContext?->semester_id)
                        ->filter(); // remove null keys if any

                    $semesterMarks = $groupedBySemester->map(function ($group) {
                        return $group->sum('mark');
                    });

                    $totalMark = $semesterMarks->avg(); // average over all semesters
                } else {
                    // Use the total mark for the filtered semester
                    $totalMark = $subjectActivities->sum('mark');
                }

                $totalCredit += $subjectCredit;

                $isPassed = $totalMark >= ($subjectActivities->sum(fn($a) => $a->activity->mark ?? 0) / 2);

                if ($isPassed) {
                    $earnedCredit += $subjectCredit;
                }

                $activityDetails = $subjectActivities->map(function ($act) {
                    return [
                        'activity_id'   => $act->activity_id,
                        'activity_name' => $act->activity->name ?? null,
                        'activity_mark' => $act->activity->mark,
                        'is_main_mark'  => $act->activity->is_main_mark ?? false,
                        'semester_id'   => $act->activity?->academicContext?->semester_id,
                        'semester_name' => $act->activity?->academicContext?->semester?->name,
                        'is_semester_second_trial' => $act->activity?->academicContext?->semester?->is_second_trial,
                        'student_mark'  => $act->mark,
                    ];
                })->values()->all();
            } else {
                $totalMark = $subjectActivities->sum('mark');
                $isPassed = $totalMark >= ($subjectActivities->sum(fn($a) => $a->activity->mark ?? 0) / 2);

                $activityDetails = $subjectActivities
                    ->groupBy(fn($act) => $act->activity?->academicContext?->semester_id)
                    ->map(function ($group) {
                        $first = $group->first();
                        return [
                            'semester_id'   => $first->activity?->academicContext?->semester_id,
                            'semester_name' => $first->activity?->academicContext?->semester?->name,
                            'is_semester_second_trial' => $first->activity?->academicContext?->semester?->is_second_trial,
                            'student_semester_total_mark' => round($group->sum('mark'), 2),
                            'activities'    => $group->map(fn($act) => [
                                'activity_id'   => $act->activity_id,
                                'activity_name' => $act->activity->name ?? null,
                                'activity_mark' => $act->activity->mark,
                                'is_main_mark'  => $act->activity->is_main_mark ?? false,
                                'student_mark'  => $act->mark,
                            ])->values()->all()
                        ];
                    })->values()->all();
            }

            $result[] = [
                'subject_id' => $subject->id,
                'subject_name' => $subject->name,
                'subject_credit' => $isBologna ? $subjectCredit : null,
                'student_total_mark' => round($totalMark, 2),
                'activities_total_mark' => round($subjectActivities->sum(fn($a) => $a->activity->mark ?? 0), 2),
                'mark_text' => $totalMark ? $this->getMarkText($totalMark) : null,
                'status' => $isPassed ? 'Passed' : 'Failed',
                'activity_details' => $activityDetails,
            ];
        }

        return [
            'total_credit' => $isBologna ? $totalCredit : null,
            'earned_credit' => $isBologna ? $earnedCredit : null,
            'subjects' => $result,
            'is_bologna' => $isBologna,
        ];
    }

    private function getMarkText(float $mark): string
    {
        if ($mark < 50) {
            return 'Failed';
        } elseif ($mark < 60) {
            return 'Sufficient';
        } elseif ($mark < 70) {
            return 'Satisfactory';
        } elseif ($mark < 80) {
            return 'Good';
        } elseif ($mark < 90) {
            return 'Very Good';
        } else {
            return 'Excellent';
        }
    }


    public function getDebtAndCreditBalance(Student $student)
    {
        $departmentId = $student->department_id;
        $schoolId = $student->school_id;
        $academicYearId = $student?->department?->academic_year_id;

        $transactions = StudentFeeTransaction::with([
            'student:id,full_name,current_school_class_id,current_section_id',
            'student.schoolClass:id,name',
            'student.section:id,name',
            'discount:id,amount,type',
            'academicContext:id,department_id,semester_id',
        ])
            ->where('student_id', $student->id)
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId, $academicYearId) {
                $query->whereHas('academicContext', function ($q) use ($departmentId, $schoolId, $academicYearId) {
                    $q->where('department_id', $departmentId)
                        ->where('school_id', $schoolId)
                        ->where('academic_year_id', $academicYearId);
                });
            })
            ->get();

        $totalDebt = $transactions->sum('debt_amount');
        $totalCredit = $transactions->sum('credit_amount');

        $totalGovDiscount = 0;
        $totalRegularDiscount = 0;
        $totalPersonalAmountDiscount = 0;
        $studyFeeDebt = optional($transactions->firstWhere('fee_type_id', FeeTypeEnum::STUDYFEE->value))->debt_amount ?? 0;

        foreach ($transactions as $item) {
            //$debt = $item->debt_amount;
            $debt = $studyFeeDebt;

            if (!empty($item->zindany_syase_discount_percentage)) {
                $totalGovDiscount += $debt * ($item->zindany_syase_discount_percentage / 100);
                continue;
            }

            if (!empty($item->shahidana_discount_percentage)) {
                $totalGovDiscount += $debt * ($item->shahidana_discount_percentage / 100);
                continue;
            }

            if (!empty($item->government_discount_percentage)) {
                $totalGovDiscount += $debt * ($item->government_discount_percentage / 100);
            }

            if ($item->discount) {
                $discount = $item->discount;
                $totalRegularDiscount += $discount->type === 'fixed'
                    ? $discount->amount
                    : ($debt * ($discount->amount / 100));
            }

            $totalPersonalAmountDiscount += $item->personal_discount_amount ?? 0;
        }

        $debtAfterAllDiscounts = $totalDebt - $totalGovDiscount - $totalRegularDiscount - $totalPersonalAmountDiscount;

        return [
            'debt_after_all_discounts' => $debtAfterAllDiscounts,
            'total_credit' => $totalCredit,
        ];
    }


    // public function assignStudentsToClasses(array $studentIds, int $classId, int $addedBy): void
    // {
    //     foreach ($studentIds as $studentId) {
    //         // Step 1: Get student and check if current class matches the assigned one
    //         $student = Student::where('id', $studentId)
    //             ->where('current_school_class_id', $classId)
    //             ->first();

    //         if ($student) {
    //             // Step 2: Check if records exist with school_class_id = null
    //             $unassignedRecords = StudentClassSubject::where('student_id', $studentId)
    //                 ->whereNull('school_class_id')
    //                 ->get();

    //             if ($unassignedRecords->isNotEmpty()) {
    //                 // Step 3a: Update all unassigned class records
    //                 foreach ($unassignedRecords as $record) {
    //                     $record->update([
    //                         'school_class_id' => $classId,
    //                         'added_by' => $addedBy,
    //                         'updated_at' => now(),
    //                     ]);
    //                 }
    //             } else {
    //                 // Step 3b: Create new record if none found
    //                 StudentClassSubject::create([
    //                     'student_id' => $studentId,
    //                     'school_class_id' => $classId,
    //                     'added_by' => $addedBy,
    //                 ]);
    //             }
    //         } else {
    //             // the students their current class doesn`t equal selected class we do nothing
    //         }
    //     }
    // }


    // public function assignStudentsToSubjects(array $studentIds, array $subjectIds, int $addedBy): void
    // {
    //     foreach ($studentIds as $studentId) {
    //         $student = Student::find($studentId);
    //         if (!$student) continue;

    //         $currentClassId = $student->current_school_class_id;

    //         foreach ($subjectIds as $subjectId) {
    //             // Look for a matching record with subject_id null and school_class_id matching current
    //             $existing = StudentClassSubject::where('student_id', $studentId)
    //                 ->whereNull('subject_id')
    //                 ->where('school_class_id', $currentClassId)
    //                 ->first();

    //             if ($existing) {
    //                 $existing->subject_id = $subjectId;
    //                 $existing->added_by = $addedBy;
    //                 $existing->save();
    //             } else {

    //                 $unassignedSubjectRecord = StudentClassSubject::where('student_id', $studentId)
    //                     ->whereNull('subject_id')
    //                     ->first();
    //                 if ($unassignedSubjectRecord) {
    //                     // Step 2a: Update the unassigned subject record
    //                     $unassignedSubjectRecord->update([
    //                         'subject_id' => $subjectId,
    //                         'school_class_id' => $currentClassId,
    //                         'added_by' => $addedBy,
    //                     ]);
    //                 } else {
    //                     StudentClassSubject::updateOrCreate(
    //                         [
    //                             'student_id' => $studentId,
    //                             'subject_id' => $subjectId,
    //                         ],
    //                         [
    //                             'school_class_id' => $currentClassId,
    //                             'added_by' => $addedBy,
    //                         ]
    //                     );
    //                 }
    //             }
    //         }
    //     }
    // }


    public function removeSubjectsFromStudents(array $studentIds, array $subjectIds): void
    {
        foreach ($studentIds as $studentId) {
            // Get current class of the student
            $student = Student::find($studentId);
            if (!$student) continue;

            $currentClassId = $student->current_school_class_id;

            // Get all relevant subject records
            $records = StudentClassSubject::where('student_id', $studentId)
                ->whereIn('subject_id', $subjectIds)
                ->get();

            foreach ($records as $record) {
                if (
                    $record->school_class_id === null ||  // if class is not assigned
                    $record->school_class_id === $currentClassId  // or class matches student's current class
                ) {
                    $record->subject_id = null;
                    $record->save();
                }
            }
        }
    }


    public function removeClassesFromStudents(array $studentIds, array $classIds): void
    {
        foreach ($studentIds as $studentId) {
            $student = Student::find($studentId);
            if (!$student) continue;

            $currentClassId = $student->current_school_class_id;

            // Only target records that match the classIds provided
            $records = StudentClassSubject::where('student_id', $studentId)
                ->whereIn('school_class_id', $classIds)
                ->get();

            foreach ($records as $record) {
                if ($record->school_class_id === $currentClassId) {
                    $record->school_class_id = null;
                    $record->save();
                }
            }
        }
    }

    public function duplicateSemesterSubjects(
        int $oldSemesterId,
        int $newSemesterId,
        int $addedBy,
        ?int $departmentId = null,
        bool $onlyFailedSubjects = false,
        float $passingMark = 50.0
    ): void {
        \Log::info("DUPLICATION START: Old Sem: {$oldSemesterId}, New Sem: {$newSemesterId}, Dept: {$departmentId}, Only Failed: " . ($onlyFailedSubjects ? 'YES' : 'NO') . ", Pass Mark: {$passingMark}");

        $oldAcademicContexts = AcademicContext::query()
            ->where('semester_id', $oldSemesterId)
            ->when($departmentId, fn($q) => $q->where('department_id', $departmentId))
            ->get();

        \Log::info("TOTAL CONTEXTS FOUND: " . $oldAcademicContexts->count());

        foreach ($oldAcademicContexts as $oldContext) {
            // 1. Find or create new AcademicContext
            $newContext = AcademicContext::firstOrCreate([
                'school_id' => $oldContext->school_id,
                'academic_year_id' => $oldContext->academic_year_id,
                'department_id' => $oldContext->department_id,
                'semester_id' => $newSemesterId,
                'school_class_id' => $oldContext->school_class_id,
                'section_id' => $oldContext->section_id,
                'subject_id' => $oldContext->subject_id,
            ]);

            // 2. Duplicate Student Assignments
            $studentAssignments = StudentClassSubject::where('academic_context_id', $oldContext->id)->get();

            // Discover which activities were used for this subject and class in the old semester
            // because Activity records might be shared across contexts.
            $activityIds = StudentActivity::where('subject_id', $oldContext->subject_id)
                ->where('school_class_id', $oldContext->school_class_id)
                ->whereHas('activity.academicContext', function ($q) use ($oldSemesterId) {
                    $q->where('semester_id', $oldSemesterId);
                })
                ->distinct()
                ->pluck('activity_id');

            $activities = Activity::whereIn('id', $activityIds)->get();

            \Log::info("Processing Context {$oldContext->id} (Sub: {$oldContext->subject_id}). Students Found: " . $studentAssignments->count() . ". Activities Found: " . $activities->count());

            foreach ($studentAssignments as $assignment) {
                if ($onlyFailedSubjects) {
                    if ($activities->isEmpty()) {
                        \Log::info("--- Skipping Student {$assignment->student_id}: No activities defined for context {$oldContext->id}");
                        continue;
                    }

                    $studentMarks = StudentActivity::where('student_id', $assignment->student_id)
                        ->where('subject_id', $oldContext->subject_id)
                        ->where('school_class_id', $oldContext->school_class_id)
                        ->whereIn('activity_id', $activities->pluck('id'))
                        ->get();

                    $totalMark = $studentMarks->sum('mark');

                    $hasMissingMainMark = $activities->where('is_main_mark', true)
                        ->filter(function ($activity) use ($studentMarks) {
                            $markRecord = $studentMarks->firstWhere('activity_id', $activity->id);
                            return $markRecord && is_null($markRecord->mark);
                        })
                        ->count() > 0;

                    \Log::info("--- Evaluate Student {$assignment->student_id}: Total Mark: {$totalMark}, Min Mark: {$passingMark}, Has Null Main: " . ($hasMissingMainMark ? 'YES' : 'NO'));

                    if ($totalMark >= $passingMark && !$hasMissingMainMark) {
                        \Log::info("--- SKIPPING Student {$assignment->student_id}: Pass condition met.");
                        continue;
                    }
                }

                \Log::info("+++ ASSIGNING Student {$assignment->student_id} to New Context {$newContext->id}");
                StudentClassSubject::updateOrCreate(
                    [
                        'student_id' => $assignment->student_id,
                        'academic_context_id' => $newContext->id,
                    ],
                    [
                        'added_by' => $addedBy,
                    ]
                );
            }

            // 3. Duplicate Staff Assignments
            $staffAssignments = StaffClassSubject::where('academic_context_id', $oldContext->id)->get();
            foreach ($staffAssignments as $assignment) {
                StaffClassSubject::updateOrCreate(
                    [
                        'staff_id' => $assignment->staff_id,
                        'academic_context_id' => $newContext->id,
                    ],
                    [
                        'added_by' => $addedBy,
                    ]
                );
            }
        }
        \Log::info("DUPLICATION END");
    }
}
