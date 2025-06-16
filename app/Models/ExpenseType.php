<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class ExpenseType extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ExpenseTypeFactory> */
    use HasFactory;

    protected $fillable = [
        'name'
    ];
}