<?php

namespace App\Services;

use App\Models\Student;
use App\Models\AcademicContext;
use App\Models\StudentClassSubject;

class StudentService
{

    public function assignStudentsToClassAndSubjects(array $students, array $filters, int $addedBy): void
    {
        $semesterId = $filters['semester_id'];

        foreach ($students as $studentData) {
            $studentId = $studentData['student_id'];
            $schoolClassId = $studentData['school_class_id'];
            $sectionId = $studentData['section_id'];
            $subjectIds = $studentData['subject_ids'];

            $student = Student::with('department')->find($studentId);
            $departmentId = $student->department_id;
            $schoolId = $student->department?->school_id;
            $academicYearId = $student->department?->academic_year_id;

            foreach ($subjectIds as $subjectId) {
                // Step 1: Create or get academic context
                $academicContext = AcademicContext::firstOrCreate(
                    [
                        'school_id' => $schoolId,
                        'academic_year_id' => $academicYearId,
                        'department_id' => $departmentId,
                        'school_class_id' => $schoolClassId,
                        'section_id' => $sectionId,
                        'semester_id' => $semesterId,
                        'subject_id' => $subjectId,
                    ]
                );

                // Step 2: Create or update student_class_subjects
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

    public function assignStudentsToClasses(array $studentIds, int $classId, int $addedBy): void
    {
        foreach ($studentIds as $studentId) {
            // Step 1: Get student and check if current class matches the assigned one
            $student = Student::where('id', $studentId)
                ->where('current_school_class_id', $classId)
                ->first();

            if ($student) {
                // Step 2: Check if records exist with school_class_id = null
                $unassignedRecords = StudentClassSubject::where('student_id', $studentId)
                    ->whereNull('school_class_id')
                    ->get();

                if ($unassignedRecords->isNotEmpty()) {
                    // Step 3a: Update all unassigned class records
                    foreach ($unassignedRecords as $record) {
                        $record->update([
                            'school_class_id' => $classId,
                            'added_by' => $addedBy,
                            'updated_at' => now(),
                        ]);
                    }
                } else {
                    // Step 3b: Create new record if none found
                    StudentClassSubject::create([
                        'student_id' => $studentId,
                        'school_class_id' => $classId,
                        'added_by' => $addedBy,
                    ]);
                }
            } else {
                // the students their current class doesn`t equal selected class we do nothing
            }
        }
    }


    public function assignStudentsToSubjects(array $studentIds, array $subjectIds, int $addedBy): void
    {
        foreach ($studentIds as $studentId) {
            $student = Student::find($studentId);
            if (!$student) continue;

            $currentClassId = $student->current_school_class_id;

            foreach ($subjectIds as $subjectId) {
                // Look for a matching record with subject_id null and school_class_id matching current
                $existing = StudentClassSubject::where('student_id', $studentId)
                    ->whereNull('subject_id')
                    ->where('school_class_id', $currentClassId)
                    ->first();

                if ($existing) {
                    $existing->subject_id = $subjectId;
                    $existing->added_by = $addedBy;
                    $existing->save();
                } else {

                    $unassignedSubjectRecord = StudentClassSubject::where('student_id', $studentId)
                        ->whereNull('subject_id')
                        ->first();
                    if ($unassignedSubjectRecord) {
                        // Step 2a: Update the unassigned subject record
                        $unassignedSubjectRecord->update([
                            'subject_id' => $subjectId,
                            'school_class_id' => $currentClassId,
                            'added_by' => $addedBy,
                        ]);
                    } else {
                        StudentClassSubject::updateOrCreate(
                            [
                                'student_id' => $studentId,
                                'subject_id' => $subjectId,
                            ],
                            [
                                'school_class_id' => $currentClassId,
                                'added_by' => $addedBy,
                            ]
                        );
                    }
                }
            }
        }
    }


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
}
