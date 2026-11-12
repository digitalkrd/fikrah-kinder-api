<?php

namespace App\Helpers;

use App\Enums\StatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class AcademicYearScope
{
    public static function apply(Builder|Relation $query, ?int $yearId = null, string $relation = 'academicContext', bool $includeYearless = false, ?array $schoolIds = null): Builder
    {
        $query = $query instanceof Relation ? $query->getQuery() : $query;

        return $query->whereHas($relation, function ($context) use ($yearId, $includeYearless, $schoolIds) {
            if ($schoolIds !== null) {
                $context->where(function ($school) use ($schoolIds, $includeYearless) {
                    $school->whereIn('school_id', $schoolIds);
                    if ($includeYearless) {
                        $school->orWhereNull('school_id');
                    }
                });
            }
            self::context($context, $yearId, $includeYearless);
        });
    }

    public static function context(Builder|Relation $query, ?int $yearId = null, bool $includeYearless = false): Builder
    {
        $query = $query instanceof Relation ? $query->getQuery() : $query;

        return $query->where(function ($context) use ($yearId, $includeYearless) {
            if ($yearId !== null) {
                $context->where('academic_year_id', $yearId)
                    ->whereHas('academicYear', fn ($year) => $year
                        ->whereColumn('academic_years.school_id', 'academic_contexts.school_id'));
            } else {
                // Resolve the active year per school, not the user's first school.
                $context->whereHas('academicYear', fn ($year) => $year
                    ->where('status_id', StatusEnum::ACTIVE->value)
                    ->whereColumn('academic_years.school_id', 'academic_contexts.school_id'));
            }
            if ($includeYearless) {
                $context->orWhereNull('academic_year_id');
            }
        });
    }
}
