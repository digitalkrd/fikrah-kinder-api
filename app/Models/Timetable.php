<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Timetable extends Model
{
    /** @use HasFactory<\Database\Factories\TimetableFactory> */
    use HasFactory;

    protected $fillable = [
        'title',
        'sort',
        'academic_context_id',
        'added_by',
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
