<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StudentAssessment extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentAssesstmentFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        // 'school_id',
        // 'department_id',
        'student_id',
        //'subject_id',
        'academic_context_id',
        // 'status',
        'date',
        // 'note',
        'added_by',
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

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    // public function subject()
    // {
    //     return $this->belongsTo(Subject::class);
    // }

    public function assessmentDetails()
    {
        return $this->hasMany(AssessmentDetail::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
