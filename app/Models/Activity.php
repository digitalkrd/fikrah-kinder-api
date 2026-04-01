<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Activity extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ActivityFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'mark',
        'sort',
        //'semester_id',
        'academic_context_id',
        'is_hidden',
        'is_main_mark',
        'added_by',
    ];

    protected $casts = [
        'is_main_mark' => 'boolean',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    // public function semester()
    // {
    //     return $this->belongsTo(Semester::class, 'semester_id');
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
