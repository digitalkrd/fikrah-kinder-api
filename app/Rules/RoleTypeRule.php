<?php

namespace App\Rules;

use Closure;
use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;

class RoleTypeRule implements ValidationRule
{
    protected array $expectedTypes;

    public function __construct(array $expectedTypes)
    {
        $this->expectedTypes = $expectedTypes;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $role = Role::find($value);

        if (!$role || !in_array($role->type, $this->expectedTypes, true)) {
            $allowed = implode(', ', $this->expectedTypes);
            $fail("The selected role must be one of the following types: {$allowed}.");
        }
    }
}
