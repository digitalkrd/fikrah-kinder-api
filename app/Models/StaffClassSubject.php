<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StaffClassSubject extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StaffClassSubjectFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'staff_id',
        // 'school_class_id',
        // 'section_id',
        // 'subject_id',
        'academic_context_id',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];


    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    // public function schoolClass()
    // {
    //     return $this->belongsTo(SchoolClass::class);
    // }

    // public function section()
    // {
    //     return $this->belongsTo(Section::class);
    // }

    // public function subject()
    // {
    //     return $this->belongsTo(Subject::class);
    // }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
