<?php

namespace App\Services;

use App\Models\School;
use App\Enums\StatusEnum;
use App\Models\ExpectedPaymentPercentage;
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

        $schoolId = $student->school_id;
        $academicYearId = !empty($filters['academic_year_id']) ? $filters['academic_year_id'] : $student->department?->academic_year_id;

        // Use the selected year's saved enrollment, not the student's current class/department.
        $contexts = $student->classSubjects->pluck('academicContext')->filter()
            ->filter(function ($context) use ($academicYearId, $schoolId, $filters) {
                if ($context->academic_year_id != $academicYearId || $context->school_id != $schoolId) {
                    return false;
                }
                if (isset($filters['allowed_department_ids']) && !in_array($context->department_id, $filters['allowed_department_ids'])) {
                    return false;
                }
                foreach (['department_id', 'school_class_id', 'section_id', 'semester_id'] as $filter) {
                    if (!empty($filters[$filter]) && $context->{$filter} != $filters[$filter]) {
                        return false;
                    }
                }
                return true;
            });
        $subjects = $contexts->pluck('subject')->filter()->unique('id')->values();
        $subjectIds = $subjects->pluck('id');
        $departmentIds = $contexts->pluck('department_id')->unique();
        $classIds = $contexts->pluck('school_class_id')->filter()->unique();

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
            ->whereIn('school_class_id', $classIds)
            ->whereIn('subject_id', $subjectIds)
            ->whereHas('activity', function ($q) {
                $q->where('is_hidden', 0);
            })
            // Activity definitions may be shared across classes/subjects. The student's
            // mark row carries the actual class and subject; use its saved enrollment.
            ->whereHas('activity.academicContext', fn ($query) => $query
                ->where('school_id', $schoolId)
                ->where('academic_year_id', $academicYearId)
                ->whereIn('department_id', $departmentIds)
                ->when(!empty($filters['semester_id']), fn ($q) => $q->where('semester_id', $filters['semester_id'])))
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


    public function getExpectedPaymentPercentage(Student $student): ?float
    {
        $year = $student->department?->academicYear;
        if (!$year || $year->school_id != $student->school_id
            || (int) $year->status_id !== StatusEnum::ACTIVE->value || !$year->start_date) {
            return null;
        }

        // Schedules use effective dates: an old year's last threshold must not carry over.
        $percentage = ExpectedPaymentPercentage::where('school_id', $student->school_id)
            ->whereDate('date', '>=', $year->start_date)
            ->when($year->end_date, fn ($query) => $query->whereDate('date', '<=', $year->end_date))
            ->whereDate('date', '<=', now()->toDateString())
            ->orderByDesc('date')->orderByDesc('id')->value('percentage');

        return $percentage === null ? null : (float) $percentage;
    }

    public function getDebtAndCreditBalance(Student $student, bool $includePreviousYears = false)
    {
        $transactions = StudentFeeTransaction::with(['discount:id,amount,type', 'academicContext:id,academic_year_id'])
            ->where('student_id', $student->id)
            ->whereHas('academicContext', function ($query) use ($student, $includePreviousYears) {
                $query->where('school_id', $student->school_id);
                if (!$includePreviousYears) {
                    $query->where('department_id', $student->department_id)
                        ->where('academic_year_id', $student->department?->academic_year_id);
                }
            })->get();
        $summary = $this->summarizeFeeTransactions($transactions);

        return [
            'debt_after_all_discounts' => $summary['total_debt_after_all_discounts'],
            'total_credit' => $summary['total_credit'],
        ];
    }

    public function summarizeFeeTransactions(\Illuminate\Support\Collection $transactions): array
    {
        $totalDebt = $transactions->sum('debt_amount');
        $totalCredit = $transactions->sum('credit_amount');
        $governmentDiscount = $regularDiscount = $personalDiscount = 0;

        // Never apply one student's/year's tuition to another student's/year's discount.
        foreach ($transactions->groupBy(fn ($item) => $item->student_id.'-'.$item->academicContext?->academic_year_id) as $yearItems) {
            $tuition = $yearItems->where('fee_type_id', FeeTypeEnum::STUDYFEE->value)->sum('debt_amount');
            foreach ($yearItems as $item) {
                if (!empty($item->zindany_syase_discount_percentage)) {
                    $governmentDiscount += $tuition * $item->zindany_syase_discount_percentage / 100;
                    continue;
                }
                if (!empty($item->shahidana_discount_percentage)) {
                    $governmentDiscount += $tuition * $item->shahidana_discount_percentage / 100;
                    continue;
                }
                $governmentDiscount += $tuition * ($item->government_discount_percentage ?? 0) / 100;
                if ($item->discount) {
                    $regularDiscount += $item->discount->type === 'fixed'
                        ? $item->discount->amount
                        : $tuition * $item->discount->amount / 100;
                }
                $personalDiscount += $item->personal_discount_amount ?? 0;
            }
        }
        $netDebt = $totalDebt - $governmentDiscount - $regularDiscount - $personalDiscount;

        return [
            'total_debt_before_any_discount' => $totalDebt,
            'total_regular_discount' => $regularDiscount,
            'government_discount' => $governmentDiscount,
            'personal_amount_discount' => $personalDiscount,
            'total_debt_after_regular_discount' => $totalDebt - $regularDiscount,
            'total_debt_after_gov_discount' => $totalDebt - $governmentDiscount,
            'total_debt_after_personal_amount_discount' => $totalDebt - $personalDiscount,
            'total_debt_after_all_discounts' => $netDebt,
            'total_credit' => $totalCredit,
            'remaining_balance' => $totalCredit - $netDebt,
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
        $oldAcademicContexts = AcademicContext::query()
            ->where('semester_id', $oldSemesterId)
            ->when($departmentId, fn($q) => $q->where('department_id', $departmentId))
            ->get();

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

            foreach ($studentAssignments as $assignment) {
                if ($onlyFailedSubjects) {
                    if ($activities->isEmpty()) {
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

                    if ($totalMark >= $passingMark && !$hasMissingMainMark) {
                        continue;
                    }
                }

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
    }
}
