<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExpectedPaymentPercentage extends Model
{
    /** @use HasFactory<\Database\Factories\ExpectedPaymentPercentageFactory> */
    use HasFactory;

    protected $fillable = [
        'date',
        'percentage',
        'added_by',
    ];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
