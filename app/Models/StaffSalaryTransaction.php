<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class StaffSalaryTransaction extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StaffSalaryTransactionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'staff_id',
        'month',
        'year',
        'date',
        'basic_salary',
        'extra_salary',
        'per_subject_price',
        'per_section_price',
        'social_security_percentage',
        'contract_salary_type',
        'employment_type',
        'monthly_working_hour',
        'per_hour_price',
        'per_day_price',
        'contract_salary',
        'total_working_days',
        'total_subjects',
        'total_sections',
        'added_amount',
        'subtracted_amount',
        'total_salary',
        'note',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
