<?php

namespace App\Services;

use App\Enums\FeeTypeEnum;
use App\Models\AcademicContext;
use App\Models\AcademicYear;
use App\Models\DepartmentSchoolClassPrice;
use App\Models\Student;
use App\Models\StudentFeeTransaction;
use Illuminate\Validation\ValidationException;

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

        $price = $this->amountFor($student);

        // Tuition is charged once for the year, independent of subjects and sections.
        $contextAttributes = [
            'school_id' => $student->school_id,
            'academic_year_id' => $year->id,
            'department_id' => $student->department_id,
            'school_class_id' => $student->current_school_class_id,
            'semester_id' => null,
            'section_id' => null,
            'subject_id' => null,
        ];
        // Rollover holds the year lock; this method also holds the student lock.
        $context = AcademicContext::where($contextAttributes)->first() ?? AcademicContext::create($contextAttributes);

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

    public function amountFor(Student $student): int|float|string
    {
        $price = config('academic_year.tuition_amount', 2000000);
        if (config("academic_year.schools.{$student->school_id}.tuition_source") === 'department_school_class_prices') {
            $prices = DepartmentSchoolClassPrice::where('department_id', $student->department_id)
                ->where('school_class_id', $student->current_school_class_id)->pluck('price');
            if ($prices->count() !== 1 || ! is_numeric($prices->first()) || (float) $prices->first() < 0) {
                throw ValidationException::withMessages([
                    'price' => "Configure one valid tuition price for student {$student->id}, department {$student->department_id}, class {$student->current_school_class_id}.",
                ]);
            }
            $price = $prices->first();
        }

        return $price;
    }
}
