<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class School extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SchoolFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'school_type_id',
    ];

    public function schoolType()
    {
        return $this->belongsTo(SchoolType::class);
    }

    public function staffs()
    {
        return $this->belongsToMany(Staff::class, 'school_staff');
    }
}
