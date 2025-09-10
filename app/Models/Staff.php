<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Staff extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StaffFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'staffs';

    protected $fillable = [
        'user_id',
        'full_name',
        'gender',
        'start_date',
        'birth_date',
        'address',
        'marital_status',
        'status_id',
        'salary',
        'type',
        'employment_type',
        'certificate',
        'specialty',
        'nationality',
        'blood_group',
        'basic_salary',
        'extra_salary',
        'per_subject_price',
        'has_social_security',
        'contract_salary_type',
        'monthly_working_hour',
        'per_section_price',
        'total_subjects',
        'total_sections',
        'per_hour_price',
        'per_day_price',
        'total_salary',
        'contract_salary',
        'total_working_days',
        'leave_request_balance',
        'remaining_leave_request_balance',
        'remaining_leave_request_hours',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class, 'department_staff');
    }

    public function schools()
    {
        return $this->belongsToMany(School::class, 'school_staff');
    }


    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function classSubjects()
    {
        return $this->hasMany(StaffClassSubject::class);
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function staffSalaryTransactions()
    {
        return $this->hasMany(StaffSalaryTransaction::class);
    }

    public function scopeExcludeSuperAdmin($query)
    {
        return $query->whereHas('user.role', function ($q) {
            $q->where('name', '!=', 'super_admin');
        });
    }
}
