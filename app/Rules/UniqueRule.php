<?php

namespace App\Rules;

use App\Models\User;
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
        
        $query = DB::table($this->table)
            ->where($this->column, $value)
            ->where('school_id', $schoolId);

        if ($this->ignoreId !== null) {
            $query->where($this->ignoreColumn, '!=', $this->ignoreId);
        }

        if ($query->exists()) {
            $fail("The {$attribute} has already been taken for this school.");
        }
    }
}
