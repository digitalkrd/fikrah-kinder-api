<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class School extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SchoolFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'school_type_id',
        'academic_kind',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function schoolType()
    {
        return $this->belongsTo(SchoolType::class);
    }

    public function staffs()
    {
        return $this->belongsToMany(Staff::class, 'school_staff');
    }

    public function attachment()
    {
        return $this->morphOne(Attachment::class, 'attachable');
    }
}
