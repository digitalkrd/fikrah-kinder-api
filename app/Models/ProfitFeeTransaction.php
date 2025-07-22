<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProfitFeeTransaction extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ProfitFeeTransactionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'academic_context_id',
        'fee_type_id',
        'discount_id',
        'date',
        'note',
        'debt_amount',
        'credit_amount',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function feeType()
    {
        return $this->belongsTo(FeeType::class);
    }

    public function discount()
    {
        return $this->belongsTo(Discount::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
