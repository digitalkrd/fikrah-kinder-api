<?php

namespace App\Rules;

use App\Models\User;
use App\Helpers\AcademicYearScope;
use App\Helpers\UtilityHelper;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class UniqueRule implements ValidationRule
{
    protected string $table;
    protected string $column;
    protected User $user;
    protected ?int $ignoreId = null;
    protected string $ignoreColumn = 'id';

    public function __construct(string $table, string $column, User $user)
    {
        $this->table = $table;
        $this->column = $column;
        $this->user = $user;
    }

    public function ignore(int $id, string $column = 'id'): static
    {
        $this->ignoreId = $id;
        $this->ignoreColumn = $column;
        return $this;
    }

    public static function for(string $table, string $column, User $user): static
    {
        return new static($table, $column, $user);
    }

    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {

        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($this->user);

        $modelClass = UtilityHelper::getModelFromTable($this->table);

        // if (!class_exists($modelClass)) {
        //     $fail("The {$attribute} cannot be validated due to an invalid model.");
        //     return;
        // }

        if ($modelClass) {
            $query = $modelClass::query()
                ->where($this->column, $value)
                ->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('school_id', $schoolId);
                    }
                });
        } else {
            $query = DB::table($this->table)
                ->whereNull('deleted_at')
                ->where($this->column, $value);
            if ($isStudent) {
                $query->where('school_id', $schoolId);
            } else {
                $query->whereIn('school_id', $schoolId);
            }
        }

        if ($modelClass && in_array($this->table, ['activities', 'homeworks', 'timetables', 'discounts'])) {
            $yearId = $this->ignoreId !== null
                ? $modelClass::with('academicContext')->find($this->ignoreId)?->academicContext?->academic_year_id
                : null;
            AcademicYearScope::apply($query, $yearId);
        }

        if ($this->ignoreId !== null) {
            $query->where($this->ignoreColumn, '!=', $this->ignoreId);
        }

        if ($query->exists()) {
            $fail(__('validation.custom.school_unique', ['attribute' => __('validation.attributes.' . $attribute)]));
        }

    }
}