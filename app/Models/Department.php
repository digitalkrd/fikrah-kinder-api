<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Department extends BaseModel
{
    /** @use HasFactory<\Database\Factories\DepartmentFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'school_id',
        'added_by',
        'academic_year_id',
    ];

    public function school()
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function staffs()
    {
        return $this->belongsToMany(Staff::class, 'department_staff');
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function departmentSchoolClassPrices()
    {
        return $this->hasMany(DepartmentSchoolClassPrice::class);
    }
}
