<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentActivity extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentActivityFactory> */
    use HasFactory;

    protected $fillable = [
        'student_id',
        'activity_id',
        'mark',
        'added_by',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
