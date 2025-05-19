<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Religion extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ReligionFactory> */
    use HasFactory;

    protected $fillable = [
        'name'
    ];
}
