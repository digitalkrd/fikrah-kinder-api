<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\Builder;

class AcademicContextAvailability
{
    /** Old references remain stored, but retired/missing definitions must not be reenrolled. */
    public static function apply(Builder $query): Builder
    {
        foreach (['school_class_id' => 'schoolClass', 'section_id' => 'section', 'subject_id' => 'subject'] as $column => $relation) {
            $query->where(fn ($q) => $q->whereNull($column)->orWhereHas($relation));
        }

        return $query;
    }
}
