<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SchoolClass extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SchoolClassFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'sort',
        'status_id',
        'added_by',
        'school_id',
        'department_id',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function departmentSchoolClassPrices()
    {
        return $this->hasMany(DepartmentSchoolClassPrice::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
