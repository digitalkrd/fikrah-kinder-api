<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StudentClassSubject extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentClassSubjectFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_id',
        // 'school_class_id',
        // 'subject_id',
        'academic_context_id',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];


    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    // public function schoolClass()
    // {
    //     return $this->belongsTo(SchoolClass::class);
    // }

    // public function subject()
    // {
    //     return $this->belongsTo(Subject::class);
    // }

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
