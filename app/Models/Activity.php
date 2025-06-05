<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Activity extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ActivityFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'mark',
        'sort',
        //'semester_id',
        'academic_context_id',
        'added_by',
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
