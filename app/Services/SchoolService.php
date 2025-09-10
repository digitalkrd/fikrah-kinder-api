<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\AcademicContext;
use App\Models\Staff;
use App\Enums\StatusEnum;
use App\Models\Shift;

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

    protected function copyDefaultSettings($school)
    {
        $settings = Setting::select('key', 'value')->where('school_id', 1)->get();
        $newSettings = $settings->map(function ($setting) use ($school) {
            return [
                'key'        => $setting->key,
                'value'      => $setting->value,
                'school_id'  => $school->id,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        })->toArray();

        Setting::insert($newSettings);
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
