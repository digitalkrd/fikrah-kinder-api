<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ActionLog extends BaseModel
{
    /** @use HasFactory<\Database\Factories\ActionLogFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'student_id',
        'old_data',
        'new_data',
        'action',
        'note',
        'added_by',
    ];

    protected $casts = [
        'old_data' => 'array',
        'new_data' => 'array',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
