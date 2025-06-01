<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AcademicContext extends Model
{
    /** @use HasFactory<\Database\Factories\AcademicContextFactory> */
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'semester_id',
        'student_id',
        'staff_id',
        'school_class_id',
        'section_id',
    ];
}
