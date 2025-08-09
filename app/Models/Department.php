<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Department extends BaseModel
{
    /** @use HasFactory<\Database\Factories\DepartmentFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'school_id',
        'added_by',
        'academic_year_id',
    ];

    protected $hidden = [
        'deleted_at',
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

    public function moduleAttachment()
    {
        return $this->morphOne(Attachment::class, 'attachable');
    }
}
