<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StaffClassSubject extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StaffClassSubjectFactory> */
    use HasFactory;

    protected $fillable = [
        'staff_id',
        // 'school_class_id',
        // 'section_id',
        // 'subject_id',
        'academic_context_id',
        'added_by',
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
