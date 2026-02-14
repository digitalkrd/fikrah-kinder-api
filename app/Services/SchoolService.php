<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\Staff;
use App\Models\FeeType;
use App\Models\Setting;
use App\Enums\StatusEnum;
use App\Enums\FeeTypeEnum;
use App\Models\Department;
use App\Models\AcademicYear;
use App\Models\AcademicContext;

class SchoolService
{
    public function handleNewSchoolSetup($school, $user)
    {
        $this->copyDefaultSettings($school);
        $this->createDefaultShift($school);
        $academicYear = $this->createAcademicYearForSchool($school);
        $department   = $this->createDepartmentForSchool($school, $academicYear, $user->id);
        $this->createAcademicContext($school, $academicYear, $department);
        $this->attachDepartmentAndSchoolToStaff($department, $school, $user->id);
    }

    public function copyDefaultSettings($school)
    {
        // $settings = Setting::select('key', 'value')->where('school_id', 1)->get();
        // $newSettings = $settings->map(function ($setting) use ($school) {
        //     return [
        //         'key'        => $setting->key,
        //         'value'      => $setting->value,
        //         'school_id'  => $school->id,
        //         'created_at' => now(),
        //         'updated_at' => now(),
        //     ];
        // })->toArray();
        // Setting::insert($newSettings);
        $schoolId = $school->id;

        Setting::where('school_id', $schoolId)->delete();

        Setting::insert([
            ['key' => 'clothing_fee', 'value' => 200000, 'school_id' => $schoolId],
            ['key' => 'first_semester_food_fee', 'value' => 150000, 'school_id' => $schoolId],
            ['key' => 'second_semester_food_fee', 'value' => 120000, 'school_id' => $schoolId],
            ['key' => 'book_fee', 'value' => 100000, 'school_id' => $schoolId],
            ['key' => 'student_identity_fee', 'value' => 10000, 'school_id' => $schoolId],
            ['key' => 'government_discount_percentage', 'value' => 15, 'school_id' => $schoolId],
            ['key' => 'zindany_syase_discount_percentage', 'value' => 25, 'school_id' => $schoolId],
            ['key' => 'shahidana_discount_percentage', 'value' => 20, 'school_id' => $schoolId],
            ['key' => 'social_security_percentage', 'value' => 5, 'school_id' => $schoolId],
            ['key' => 'diploma_per_hour_price', 'value' => 50000, 'school_id' => $schoolId],
            ['key' => 'bachelor_per_hour_price', 'value' => 70000, 'school_id' => $schoolId],
            ['key' => 'master_per_hour_price', 'value' => 100000, 'school_id' => $schoolId],
            ['key' => 'phd_per_hour_price', 'value' => 150000, 'school_id' => $schoolId],
            ['key' => 'leave_request_balance', 'value' => 7, 'school_id' => $schoolId],
            ['key' => 'is_student_feedback_enabled', 'value' => 0, 'school_id' => $schoolId],
        ]);
    }

    protected function createDefaultShift($school)
    {
        Shift::create([
            'name' => 'morning',
            'school_id' => $school->id
        ]);
    }

    protected function createAcademicYearForSchool($school)
    {
        return AcademicYear::create([
            'title'      => date('Y') . '-' . (date('Y') + 1),
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date'   => now()->endOfYear()->toDateString(),
            'sort'       => 1,
            'school_id'  => $school->id,
            'status_id'  => StatusEnum::ACTIVE->value,
        ]);
    }

    protected function createDepartmentForSchool($school, $academicYear, $addedBy)
    {
        return Department::create([
            'name'             => $school->name,
            'school_id'        => $school->id,
            'added_by'         => $addedBy,
            'academic_year_id' => $academicYear->id,
        ]);
    }

    protected function createAcademicContext($school, $academicYear, $department)
    {
        AcademicContext::create([
            'school_id'        => $school->id,
            'academic_year_id' => $academicYear->id,
            'department_id'    => $department->id,
        ]);
    }

    protected function attachDepartmentAndSchoolToStaff($department, $school, $userId)
    {
        $staff = Staff::where('user_id', $userId)->first();
        if ($staff) {
            $staff->departments()->syncWithoutDetaching($department->id);
            $staff->schools()->syncWithoutDetaching($school->id);
        }
    }
}
