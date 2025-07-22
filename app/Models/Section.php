<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Section extends BaseModel
{
    /** @use HasFactory<\Database\Factories\SectionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'status_id',
        'sort',
        'language_id',
        'added_by',
        'school_id',
        'department_id',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function language()
    {
        return $this->belongsTo(Language::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
