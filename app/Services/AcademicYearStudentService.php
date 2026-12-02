<?php

namespace App\Services;

use App\Enums\AcademicKindEnum;
use App\Enums\StatusEnum;
use App\Models\AcademicContext;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentClassSubject;
use Illuminate\Validation\ValidationException;

class AcademicYearStudentService
{
    public function __construct(
        private StudentService $results,
        private AcademicYearTuitionService $tuition,
    ) {}

    // Called inside the job's transaction, after preparing the new-year contexts.
    public function enroll(Student $student, AcademicYear $previousYear, AcademicYear $newYear, int $addedBy): void
    {
        $student = $student->newQuery()->whereKey($student->id)->lockForUpdate()->firstOrFail();

        $schoolRules = config("academic_year.schools.{$student->school_id}", []);
        if (($schoolRules['skip_inactive_students'] ?? false)
            && (int) $student->status_id !== StatusEnum::ACTIVE->value) {
            return;
        }
        if (! empty($schoolRules['final_class_ids']) && (int) $student->status_id === StatusEnum::GRADUATED->value) {
            return;
        }

        // A retry must not promote an already enrolled student a second time.
        $alreadyEnrolled = StudentClassSubject::query()
            ->where('student_id', $student->id)
            ->whereHas('academicContext', fn ($query) => $query
                ->where('school_id', $student->school_id)
                ->where('department_id', $student->department_id)
                ->where('academic_year_id', $newYear->id)
                ->whereNotNull('section_id'))
            ->exists();

        if ($alreadyEnrolled) {
            $this->tuition->createDebt($student, $newYear, $addedBy);

            return;
        }

        $expectedSubjects = StudentClassSubject::query()
            ->with('academicContext')
            ->where('student_id', $student->id)
            ->whereHas('academicContext', fn ($query) => $query
                ->where('academic_year_id', $previousYear->id)
                ->where('school_id', $student->school_id)
                ->where('department_id', $student->department_id)
                ->where('school_class_id', $student->current_school_class_id)
                ->whereNotNull('subject_id')
                ->when($schoolRules['exclude_retired_contexts'] ?? false, fn ($query) => $query->whereHas('subject')))
            ->get()->pluck('academicContext.subject_id')->unique()->values();

        $results = $this->results->calculateStudentSubjectsMark($student->id, [
            'academic_year_id' => $previousYear->id,
            'semester_id' => null,
        ]);
        $marks = collect($results['subjects'] ?? [])->keyBy('subject_id');
        $passingMark = (float) config('academic_year.passing_mark', 50);
        $passed = $expectedSubjects->isNotEmpty() && $expectedSubjects->every(
            fn ($subjectId) => isset($marks[$subjectId]['student_total_mark'])
                && $marks[$subjectId]['student_total_mark'] >= $passingMark
        );

        $kindergartenClasses = $schoolRules['kindergarten_class_ids'] ?? [];
        if (in_array($student->current_school_class_id, $kindergartenClasses)
            && ($schoolRules['auto_promote_kindergarten'] ?? false)) {
            $passed = true;
        }

        $class = $student->schoolClass;
        if (! $class) {
            throw ValidationException::withMessages(['class' => "Student {$student->id} has no current class."]);
        }
        $targetClass = $class;
        if ($passed) {
            $isFinal = in_array($class->id, $schoolRules['final_class_ids'] ?? []);
            if ($isFinal && (int) $student->school?->academic_kind === AcademicKindEnum::INSTITUTE->value) {
                $student->update(['status_id' => StatusEnum::GRADUATED->value]);

                return;
            }
            if (in_array($class->id, $schoolRules['manual_promotion_class_ids'] ?? [])
                && ! isset($schoolRules['promotion_overrides'][$class->id])) {
                throw ValidationException::withMessages([
                    'promotion' => "Choose the programming/network destination for student {$student->id} before rollover.",
                ]);
            }
            $override = $schoolRules['promotion_overrides'][$class->id] ?? null;
            if ($override !== null) {
                $targetClass = SchoolClass::where('school_id', $student->school_id)->find($override);
                if (! $targetClass) {
                    throw ValidationException::withMessages(['class' => "Invalid promotion target {$override} for student {$student->id}."]);
                }
            } elseif (! $isFinal) {
                $nextHigherSort = ($schoolRules['progression'] ?? null) === 'next_higher_sort';
                $candidates = SchoolClass::query()
                    ->where('school_id', $student->school_id)
                    ->where('department_id', $student->department_id)
                    ->where('sort', $nextHigherSort ? '>' : '=', $nextHigherSort ? $class->sort : $class->sort + 1)
                    ->orderBy('sort')->orderBy('id')->get();
                $nextClass = $candidates->first();
                if ($nextHigherSort && $nextClass && $candidates->where('sort', $nextClass->sort)->count() > 1) {
                    throw ValidationException::withMessages([
                        'promotion' => "More than one next class is available for student {$student->id}; choose a destination before rollover.",
                    ]);
                }
                $targetClass = $nextClass ?? $class;
            }
        }
        $targetClassId = $targetClass->id;
        $targetDepartmentId = $targetClass->department_id;
        $allowNoSubjects = in_array($targetClassId, $kindergartenClasses);

        // Contexts are authoritative; classmates' assignments point to these same records.
        $contexts = AcademicContext::query()
            ->where('school_id', $student->school_id)
            ->where('department_id', $targetDepartmentId)
            ->where('academic_year_id', $newYear->id)
            ->when($schoolRules['exclude_retired_contexts'] ?? false, fn ($query) => \App\Helpers\AcademicContextAvailability::apply($query))
            ->where('school_class_id', $targetClassId)
            ->whereNotNull('section_id')
            ->when(! $allowNoSubjects, fn ($query) => $query->whereNotNull('subject_id'))
            ->orderBy('section_id')->orderBy('id')->get();

        if ($contexts->isEmpty()) {
            throw ValidationException::withMessages([
                'subjects' => "No section subjects configured for student {$student->id}, department {$targetDepartmentId}, class {$targetClassId}, year {$newYear->id}.",
            ]);
        }

        // Choose the least populated available section within this department/class.
        $sectionId = $contexts->pluck('section_id')->unique()->sortBy(function ($sectionId) use ($student, $newYear, $targetClassId, $targetDepartmentId) {
            return StudentClassSubject::query()
                ->whereHas('academicContext', fn ($query) => $query
                    ->where('school_id', $student->school_id)
                    ->where('department_id', $targetDepartmentId)
                    ->where('academic_year_id', $newYear->id)
                    ->where('school_class_id', $targetClassId)
                    ->where('section_id', $sectionId))
                ->distinct()->count('student_id');
        })->first();

        $student->update([
            'department_id' => $targetDepartmentId,
            'current_school_class_id' => $targetClassId,
            'current_section_id' => $sectionId,
        ]);
        foreach ($contexts->where('section_id', $sectionId) as $context) {
            $attributes = ['student_id' => $student->id, 'academic_context_id' => $context->id];
            if (! StudentClassSubject::where($attributes)->exists()) {
                StudentClassSubject::create($attributes + ['added_by' => $addedBy]);
            }
        }
        $this->tuition->createDebt($student, $newYear, $addedBy);
    }
}
