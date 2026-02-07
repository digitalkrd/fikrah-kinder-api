<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Subject extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SubjectFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'credit',
        'status_id',
        'on_campus',
        'off_campus',
        'theory',
        'practical',
        'module_code',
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

    public function academicContexts()
    {
        return $this->hasMany(AcademicContext::class, 'subject_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function moduleDescriptorAttachment()
    {
        return $this->morphOne(Attachment::class, 'attachable')
                ->where('file_path', 'like', '%subjects/attachments%');
    }

     public function bolognaProcessProgramAttachment()
    {
        return $this->morphOne(Attachment::class, 'attachable')
            ->where('file_path', 'like', '%subjects/bologna-process-programs%');
    }
}
