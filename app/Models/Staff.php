<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Staff extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StaffFactory> */
    use HasFactory;

    protected $table = 'staffs';

    protected $fillable = [
        'user_id',
        'department_id',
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
        'added_by',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function classSubjects()
    {
        return $this->hasMany(StaffClassSubject::class);
    }
}
