<?php

namespace App\Services;

use App\Enums\FeeTypeEnum;
use App\Models\AcademicContext;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentFeeTransaction;

class AcademicYearTuitionService
{
    public function findFeeForYear(Student $student, int $yearId, int $feeTypeId): ?StudentFeeTransaction
    {
        // A fee belongs to the student/year, not to whichever section context is found first.
        return StudentFeeTransaction::where('student_id', $student->id)
            ->where('fee_type_id', $feeTypeId)
            ->where('credit_amount', 0)
            ->whereHas('academicContext', fn ($context) => $context
                ->where('school_id', $student->school_id)->where('academic_year_id', $yearId))
            ->orderByDesc('debt_amount')->orderBy('id')->first();
    }

    public function createDebt(Student $student, AcademicYear $year, int $addedBy): void
    {
        // Serialize fee creation for this student, including concurrent job attempts.
        $student->newQuery()->whereKey($student->id)->lockForUpdate()->firstOrFail();

        $exists = StudentFeeTransaction::query()
            ->where('student_id', $student->id)
            ->where('fee_type_id', FeeTypeEnum::STUDYFEE->value)
            ->whereHas('academicContext', fn ($query) => $query
                ->where('school_id', $student->school_id)
                ->where('academic_year_id', $year->id))
            ->exists();

        if ($exists) {
            return;
        }

        $price = config('academic_year.tuition_amount', 2000000);

        // Tuition is charged once for the year, independent of subjects and sections.
        $context = AcademicContext::firstOrCreate([
            'school_id' => $student->school_id,
            'academic_year_id' => $year->id,
            'department_id' => $student->department_id,
            'school_class_id' => $student->current_school_class_id,
            'semester_id' => null,
            'section_id' => null,
            'subject_id' => null,
        ]);

        StudentFeeTransaction::create([
            'student_id' => $student->id,
            'academic_context_id' => $context->id,
            'fee_type_id' => FeeTypeEnum::STUDYFEE->value,
            'date' => now(),
            'note' => FeeTypeEnum::labelByValue(FeeTypeEnum::STUDYFEE->value),
            'debt_amount' => $price,
            'credit_amount' => 0,
            'added_by' => $addedBy,
        ]);
    }
}
