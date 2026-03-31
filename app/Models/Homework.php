<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Homework extends BaseModel
{
    /** @use HasFactory<\Database\Factories\HomeworkFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'homeworks';

    protected $fillable = [
        'title',
        'academic_context_id',
        // 'school_class_id',
        // 'section_id',
        // 'subject_id',
        'start_date',
        'end_date',
        'mark',
        'description',
        'link',
        'has_link',
        'status_id',
        'study_liaison',
        'added_by'
    ];

    protected $casts = [
        'has_link' => 'boolean',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    // public function schoolClass()
    // {
    //     return $this->belongsTo(SchoolClass::class);
    // }

    // public function section()
    // {
    //     return $this->belongsTo(Section::class, 'section_id');
    // }

    // public function subject()
    // {
    //     return $this->belongsTo(Subject::class, 'subject_id');
    // }

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
