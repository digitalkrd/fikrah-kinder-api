<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StudentActivity extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentActivityFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_id',
        'activity_id',
        'subject_id',
        'school_class_id',
        'mark',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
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
