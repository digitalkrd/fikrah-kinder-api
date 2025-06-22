<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class FeeType extends BaseModel
{
    /** @use HasFactory<\Database\Factories\FeeTypeFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'added_by',
    ];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
