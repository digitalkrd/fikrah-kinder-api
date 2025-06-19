<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class DepartmentSchoolClassPrice extends BaseModel
{
    /** @use HasFactory<\Database\Factories\DepartmentSchoolClassPriceFactory> */
    use HasFactory;

    protected $fillable = [
        'department_id',
        'school_class_id',
        'price',
        'added_by',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
