<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SchoolType extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SchoolTypeFactory> */
    use HasFactory, SoftDeletes;

    protected $hidden = [
        'deleted_at',
    ];
}
