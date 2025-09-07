<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LeaveRequest extends Model
{
    /** @use HasFactory<\Database\Factories\LeaveRequestFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'academic_context_id',
        'category',
        'status_id',
        'start_date',
        'end_date',
        'type',
        'total_hour',
        'note',
        'staff_id',
        'added_by'
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }
}
