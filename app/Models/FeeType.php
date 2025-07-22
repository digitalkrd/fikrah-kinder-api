<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FeeType extends BaseModel
{
    /** @use HasFactory<\Database\Factories\FeeTypeFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'added_by',
        'school_id',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
