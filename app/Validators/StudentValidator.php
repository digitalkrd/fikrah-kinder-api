<?php
// app/Validators/StaffValidator.php

namespace App\Validators;

use App\Enums\RoleTypeEnum;
use App\Rules\RoleTypeRule;
use Illuminate\Validation\Rule;

class StudentValidator
{
    public static function updateStudentRules($user, $student): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone_number' => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone_number')->ignore($user->id)],
            'role_id' => ['required', 'exists:roles,id', new RoleTypeRule([RoleTypeEnum::STUDENT->value])],
            'password' => 'nullable|string|min:6',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:5120',
            'certificate_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',

            'full_name' => 'required|array',
            'full_name.en' => 'nullable|string|max:255',
            'full_name.ar' => 'nullable|string|max:255',
            'full_name.ckb' => 'required|string|max:255',
            'record_page_number' => 'nullable|string|max:100',
            //'student_code' => ['required', 'string', Rule::unique('students', 'student_code')->ignore($student->id)],
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'required|exists:departments,id',
            'current_school_class_id' => 'required|exists:school_classes,id',
            'current_section_id' => 'required|exists:sections,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'birth_date' => 'required|date|before:today',
            'religion_id' => 'nullable|exists:religions,id',
            'gender' => 'required|in:male,female,other',
            'blood_group' => 'nullable|string|max:5',
            'admission_date' => 'required|date',
            'guardian_id' => 'nullable|exists:guardians,id',
            'birth_place' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:500',
            'status_id' => 'required|exists:statuses,id',
            'national_card_number' => 'nullable|string|max:100',
            'average_mark' => 'nullable|numeric|min:0|max:100',
            'parwarda_student_code' => 'nullable|string|max:100',
            'mother_full_name' => 'nullable|string|max:255',
            'uniform_size' => 'nullable|string|max:50',
            'is_zindany_syase' => 'nullable|boolean',
            'is_shahidana' => 'nullable|boolean',
            'has_clothing' => 'nullable|boolean',
            'has_student_identity' => 'nullable|boolean',
            'has_first_semester_food' => 'nullable|boolean',
            'has_second_semester_food' => 'nullable|boolean',
            'has_book' => 'nullable|boolean',
            'registered_school' => 'nullable|string|max:255',
        ];
    }

    public static function storeStudentRules(): array
    {
        return [
            // User
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
            'phone_number' => 'nullable|string|max:20|unique:users,phone_number',
            'role_id' => ['required', 'exists:roles,id', new RoleTypeRule([RoleTypeEnum::STUDENT->value])],
            'password' => 'required|string|min:6',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:5120',
            'certificate_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',


            // Student fields
            'full_name' => 'required|array',
            'full_name.en' => 'nullable|string|max:255',
            'full_name.ar' => 'nullable|string|max:255',
            'full_name.ckb' => 'required|string|max:255',
            'record_page_number' => 'nullable|string|max:100',
            //'student_code' => 'required|string|max:100|unique:students,student_code',
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'required|exists:departments,id',
            'current_school_class_id' => 'required|exists:school_classes,id',
            'current_section_id' => 'required|exists:sections,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'birth_date' => 'required|date|before:today',
            'religion_id' => 'nullable|exists:religions,id',
            'gender' => 'required|in:male,female,other',
            'blood_group' => 'nullable|string|max:5',
            'admission_date' => 'required|date',
            'guardian_id' => 'nullable|exists:guardians,id',
            'birth_place' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:500',
            'status_id' => 'required|exists:statuses,id',
            'national_card_number' => 'nullable|string|max:100',
            'average_mark' => 'nullable|numeric|min:0|max:100',
            'parwarda_student_code' => 'nullable|string|max:100',
            'mother_full_name' => 'nullable|string|max:255',
            'uniform_size' => 'nullable|string|max:50',
            'is_zindany_syase' => 'nullable|boolean',
            'is_shahidana' => 'nullable|boolean',
            'has_clothing' => 'nullable|boolean',
            'has_student_identity' => 'nullable|boolean',
            'has_first_semester_food' => 'nullable|boolean',
            'has_second_semester_food' => 'nullable|boolean',
            'has_book' => 'nullable|boolean',
            'registered_school' => 'nullable|string|max:255',
        ];
    }
}
