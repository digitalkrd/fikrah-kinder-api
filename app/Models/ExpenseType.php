<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ExpenseType extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ExpenseTypeFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'school_id',
    ];

    protected $hidden = [
        'deleted_at',
    ];
}
