<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Timetable extends Model
{
    /** @use HasFactory<\Database\Factories\TimetableFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'sort',
        'academic_context_id',
        'type',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function attachment()
    {
        return $this->morphOne(Attachment::class, 'attachable');
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
