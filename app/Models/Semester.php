<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Semester extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SemesterFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'department_id',
        'status_id',
        'sort',
        'added_by',
        'school_id',
        'is_second_trial',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
