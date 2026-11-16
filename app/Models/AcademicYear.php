<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class AcademicYear extends BaseModel
{
    /** @use HasFactory<\Database\Factories\AcademicYearFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'status_id',
        'start_date',
        'end_date',
        'sort',
        'school_id',
    ];

    protected $casts = ['is_locked' => 'boolean'];

    protected $hidden = [
        'deleted_at',
    ];
}
