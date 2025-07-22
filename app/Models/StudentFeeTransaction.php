<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StudentFeeTransaction extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentFeeTransactionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_id',
        'academic_context_id',
        'fee_type_id',
        'discount_id',
        'government_discount_percentage',
        'zindany_syase_discount_percentage',
        'shahidana_discount_percentage',
        'personal_discount_amount',
        'date',
        'note',
        'debt_amount',
        'credit_amount',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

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
