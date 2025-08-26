<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpectedPaymentPercentage extends Model
{
    /** @use HasFactory<\Database\Factories\ExpectedPaymentPercentageFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'date',
        'percentage',
        'added_by',
        'school_id',
    ];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
