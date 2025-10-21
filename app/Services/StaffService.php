<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\Department;
use App\Models\AcademicContext;
use App\Models\StaffClassSubject;
use Illuminate\Validation\ValidationException;

class StaffService
{

    public function assignStaffsToClassAndSubjects(array $staffs, array $filters, int $addedBy): void
    {
        $semesterId = $filters['semester_id'];
        $departmentId = $filters['department_id'];

        foreach ($staffs as $staff) {
            $staffId = $staff['staff_id'];
            $classIds = $staff['school_class_ids'];
            $sectionIds = $staff['section_ids'];
            $subjectIds = $staff['subject_ids'];

            $department = Department::select('school_id', 'academic_year_id')->find($departmentId);
            $schoolId = $department?->school_id;
            $academicYearId = $department?->academic_year_id;

            foreach ($classIds as $classId) {
                foreach ($sectionIds as $sectionId) {
                    foreach ($subjectIds as $subjectId) {
                        // Step 1: Create or get academic context
                        $academicContext = AcademicContext::firstOrCreate(
                            [
                                'school_id' => $schoolId,
                                'academic_year_id' => $academicYearId,
                                'department_id' => $departmentId,
                                'school_class_id' => $classId,
                                'section_id' => $sectionId,
                                'semester_id' => $semesterId,
                                'subject_id' => $subjectId,
                            ]
                        );

                        // Step 2: Create or update staff_class_subjects
                        StaffClassSubject::updateOrCreate(
                            [
                                'staff_id' => $staffId,
                                'academic_context_id' => $academicContext->id,
                            ],
                            [
                                'added_by' => $addedBy,
                            ]
                        );
                    }
                }
            }
        }
    }

    public function assignStaffsToClasses(array $staffs, array $filters, int $addedBy): void
    {
        $departmentId = $filters['department_id'];

        foreach ($staffs as $staffData) {
            $staffId = $staffData['staff_id'];
            $schoolClassIds = $staffData['school_class_ids'];
            $sectionIds = $staffData['section_ids'];

            $staff = Staff::with('departments')->find($staffId);

            $department = $staff->departments()->where('departments.id', $departmentId)->first();
            if (!$department) {
                throw ValidationException::withMessages([
                    'department_id' => "Staff ID $staffId is not assigned to department ID $departmentId"
                ]);
            }

            $schoolId = $department->school_id;
            $academicYearId = $department->academic_year_id;

            if (!$schoolId || !$academicYearId || !$departmentId) {
                throw ValidationException::withMessages([
                    'context' => "Missing academic year or school for staff ID: $staffId"
                ]);
            }

            foreach ($schoolClassIds as $schoolClassId) {
                foreach ($sectionIds as $sectionId) {

                    // Base context logic
                    $baseContext = AcademicContext::where('school_id', $schoolId)
                        ->where('academic_year_id', $academicYearId)
                        ->where('department_id', $departmentId)
                        ->whereNull('school_class_id')
                        ->whereNull('section_id')
                        ->first();

                    if ($baseContext) {
                        $baseContext->update([
                            'school_class_id' => $schoolClassId,
                            'section_id' => $sectionId,
                        ]);
                        $academicContext = $baseContext;
                    } else {
                        $existingContext = AcademicContext::where('school_id', $schoolId)
                            ->where('academic_year_id', $academicYearId)
                            ->where('department_id', $departmentId)
                            ->where('school_class_id', $schoolClassId)
                            ->where('section_id', $sectionId)
                            ->first();

                        if ($existingContext) {
                            $academicContext = $existingContext;
                        } else {
                            $academicContext = AcademicContext::create([
                                'school_id' => $schoolId,
                                'academic_year_id' => $academicYearId,
                                'department_id' => $departmentId,
                                'school_class_id' => $schoolClassId,
                                'section_id' => $sectionId,
                            ]);
                        }
                    }

                    StaffClassSubject::updateOrCreate(
                        [
                            'staff_id' => $staffId,
                            'academic_context_id' => $academicContext->id,
                        ],
                        [
                            'added_by' => $addedBy,
                        ]
                    );
                }
            }
        }
    }


    public function assignStaffsToSubjects(array $staffs, array $filters, int $addedBy): void
    {
        $semesterIds = $filters['semester_ids'];
        $departmentId = $filters['department_id'];
        $schoolClassId = $filters['school_class_id'];
        $sectionId = $filters['section_id'];

        foreach ($staffs as $staffData) {
            $staffId = $staffData['staff_id'];
            $subjectIds = $staffData['subject_ids'];

            $staff = Staff::with('departments')->find($staffId);

            $department = $staff->departments()->where('departments.id', $departmentId)->first();
            if (!$department) {
                throw ValidationException::withMessages([
                    'department_id' => "Staff ID $staffId is not assigned to department ID $departmentId"
                ]);
            }

            $schoolId = $department->school_id;
            $academicYearId = $department->academic_year_id;

            if (!$schoolId || !$academicYearId || !$departmentId) {
                throw ValidationException::withMessages([
                    'context' => "Missing academic context data for staff ID: $staffId"
                ]);
            }

            $existingAcademicContextIds = AcademicContext::where('school_id', $schoolId)
                ->where('academic_year_id', $academicYearId)
                ->where('department_id', $departmentId)
                ->where('school_class_id', $schoolClassId)
                ->where('section_id', $sectionId)
                ->whereIn('semester_id', $semesterIds)
                ->pluck('id');

            StaffClassSubject::query()
                ->where('staff_id', $staffId)
                ->whereIn('academic_context_id', $existingAcademicContextIds)
                ->delete();

            foreach ($subjectIds as $subjectId) {
                foreach ($semesterIds as $semesterId) {
                    // Step 1: Check for a base context (without subject_id)
                    $baseContext = AcademicContext::where('school_id', $schoolId)
                        ->where('academic_year_id', $academicYearId)
                        ->where('department_id', $departmentId)
                        ->where('school_class_id', $schoolClassId)
                        ->where('section_id', $sectionId)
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
                            ->where('school_class_id', $schoolClassId)
                            ->where('section_id', $sectionId)
                            ->where('semester_id', $semesterId)
                            ->where('subject_id', $subjectId)
                            ->first();

                        if ($existingContext) {
                            $academicContext = $existingContext;
                        } else {
                            // Step 3: Create new academic context
                            $academicContext = AcademicContext::create([
                                'school_id' => $schoolId,
                                'academic_year_id' => $academicYearId,
                                'department_id' => $departmentId,
                                'school_class_id' => $schoolClassId,
                                'section_id' => $sectionId,
                                'semester_id' => $semesterId,
                                'subject_id' => $subjectId,
                                // 'school_class_id' => ,
                                // 'section_id' => ,
                            ]);
                        }
                    }

                    StaffClassSubject::updateOrCreate(
                        [
                            'staff_id' => $staffId,
                            'academic_context_id' => $academicContext->id,
                        ],
                        [
                            'added_by' => $addedBy,
                        ]
                    );
                }
            }
        }
    }


    // public function assignStaffToClasses(array $staffIds, array $classIds, ?array $sectionIds, int $addedBy): void
    // {
    //     foreach ($staffIds as $staffId) {
    //         foreach ($classIds as $classId) {
    //             foreach ($sectionIds as $sectionId) {
    //                 StaffClassSubject::updateOrCreate(
    //                     [
    //                         'staff_id' => $staffId,
    //                         'school_class_id' => $classId,
    //                         'section_id' => $sectionId,
    //                     ],
    //                     [
    //                         'added_by' => $addedBy,
    //                     ]
    //                 );
    //             }
    //         }
    //     }
    // }

    public function assignStaffToClasses(array $staffIds, array $classIds, ?array $sectionIds, int $addedBy): void
    {
        // Prevent null or empty $sectionIds error:
        $sectionIds = $sectionIds ?: [null]; // if null, treat as array with null to loop once

        foreach ($staffIds as $staffId) {
            $subjectIds = StaffClassSubject::where('staff_id', $staffId)
                ->whereNotNull('subject_id')
                ->pluck('subject_id')
                ->toArray();

            foreach ($classIds as $classId) {
                foreach ($sectionIds as $sectionId) {

                    // Case: No subjects assigned for this staff yet
                    if (empty($subjectIds)) {
                        StaffClassSubject::updateOrCreate(
                            [
                                'staff_id' => $staffId,
                                'school_class_id' => $classId,
                                'section_id' => $sectionId,
                                'subject_id' => null,
                            ],
                            [
                                'added_by' => $addedBy,
                            ]
                        );
                        continue; // skip to next sectionId
                    }

                    // Staff has subjects assigned, process each
                    foreach ($subjectIds as $subjectId) {

                        // CASE 0: Fully unassigned row (null subject, class, section)
                        $fullyUnassigned = StaffClassSubject::where('staff_id', $staffId)
                            ->whereNull('subject_id')
                            ->whereNull('school_class_id')
                            ->whereNull('section_id')
                            ->first();

                        if ($fullyUnassigned) {
                            $fullyUnassigned->update([
                                'subject_id' => $subjectId,
                                'school_class_id' => $classId,
                                'section_id' => $sectionId,
                                'added_by' => $addedBy,
                            ]);
                            continue; // next subjectId
                        }

                        // CASE 1: Only subject assigned
                        $unassignedClass = StaffClassSubject::where('staff_id', $staffId)
                            ->where('subject_id', $subjectId)
                            ->whereNull('school_class_id')
                            ->whereNull('section_id')
                            ->first();

                        if ($unassignedClass) {
                            $unassignedClass->update([
                                'school_class_id' => $classId,
                                'section_id' => $sectionId,
                                'added_by' => $addedBy,
                            ]);
                            continue;
                        }

                        // CASE 2: Only class/section assigned
                        $unassignedSubject = StaffClassSubject::where('staff_id', $staffId)
                            ->where('school_class_id', $classId)
                            ->where('section_id', $sectionId)
                            ->whereNull('subject_id')
                            ->first();

                        if ($unassignedSubject) {
                            $unassignedSubject->update([
                                'subject_id' => $subjectId,
                                'added_by' => $addedBy,
                            ]);
                            continue;
                        }

                        // CASE 3: Full combination not assigned yet
                        StaffClassSubject::updateOrCreate(
                            [
                                'staff_id' => $staffId,
                                'subject_id' => $subjectId,
                                'school_class_id' => $classId,
                                'section_id' => $sectionId,
                            ],
                            [
                                'added_by' => $addedBy,
                            ]
                        );
                    }
                }
            }
        }
    }



    public function assignStaffToSubjects(array $staffIds, array $subjectIds, int $addedBy): void
    {
        foreach ($staffIds as $staffId) {
            // Get only combinations with subject_id = null and class/section not null
            $existingCombinations = StaffClassSubject::where('staff_id', $staffId)
                ->whereNotNull('school_class_id')
                ->whereNotNull('section_id')
                ->whereNull('subject_id')
                ->get();

            foreach ($existingCombinations as $combo) {
                $classId = $combo->school_class_id;
                $sectionId = $combo->section_id;

                foreach ($subjectIds as $subjectId) {
                    // First try to fill the existing null subject_id
                    $existing = StaffClassSubject::where('staff_id', $staffId)
                        ->where('school_class_id', $classId)
                        ->where('section_id', $sectionId)
                        ->whereNull('subject_id')
                        ->first();

                    if ($existing) {
                        $existing->subject_id = $subjectId;
                        $existing->save();
                    } else {
                        // Now use updateOrCreate to avoid duplicate entries
                        StaffClassSubject::updateOrCreate(
                            [
                                'staff_id' => $staffId,
                                'school_class_id' => $classId,
                                'section_id' => $sectionId,
                                'subject_id' => $subjectId,
                            ],
                            [
                                'added_by' => $addedBy,
                            ]
                        );
                    }
                }
            }
        }
    }



    public function removeSubjectsFromStaff(array $staffIds, array $subjectIds): void
    {
        $records = StaffClassSubject::whereIn('staff_id', $staffIds)
            ->whereIn('subject_id', $subjectIds)
            ->get();

        foreach ($records as $record) {
            $record->subject_id = null;
            $record->save();
        }
    }


    public function removeClassesFromStaff(array $staffIds, array $classIds, array $sectionIds): void
    {
        $records = StaffClassSubject::whereIn('staff_id', $staffIds)
            ->where(function ($query) use ($classIds, $sectionIds) {
                $query->whereIn('school_class_id', $classIds)
                    ->orWhereIn('section_id', $sectionIds);
            })
            ->get();

        foreach ($records as $record) {
            $updated = false;

            if (in_array($record->school_class_id, $classIds)) {
                $record->school_class_id = null;
                $updated = true;
            }

            if (in_array($record->section_id, $sectionIds)) {
                $record->section_id = null;
                $updated = true;
            }

            if ($updated) {
                $record->save();
            }
        }
    }
}
