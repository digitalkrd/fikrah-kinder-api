<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Notification extends BaseModel
{
    /** @use HasFactory<\Database\Factories\NotificationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'body',
        // 'school_id',
        // 'department_id',
        // 'subject_id',
        // 'section_id',
        // 'school_class_id',
        'student_id',
        'academic_context_id',
        'added_by',
        'is_for_staff',
        'is_for_student',
        'filter_flags',
    ];

    protected $casts = [
        'title' => 'array',
        'body' => 'array',
        'filter_flags' => 'array',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    // public function school()
    // {
    //     return $this->belongsTo(School::class);
    // }

    // public function department()
    // {
    //     return $this->belongsTo(Department::class);
    // }

    // public function subject()
    // {
    //     return $this->belongsTo(Subject::class);
    // }

    // public function section()
    // {
    //     return $this->belongsTo(Section::class);
    // }

    // public function schoolClass()
    // {
    //     return $this->belongsTo(SchoolClass::class);
    // }

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function seenByUsers()
    {
        return $this->belongsToMany(User::class)
            ->withPivot('is_seen')
            ->withTimestamps();
    }
}
