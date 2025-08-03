<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Expense extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ExpenseFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'amount',
        'note',
        'academic_context_id',
        'school_id',
        'expense_type_id',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function attachment()
    {
        return $this->morphOne(Attachment::class, 'attachable');
    }

    public function expenseType()
    {
        return $this->belongsTo(ExpenseType::class);
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}