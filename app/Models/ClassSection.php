<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ClassSection extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ClassSectionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'school_class_id',
        'section_id',
        'added_by'
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
