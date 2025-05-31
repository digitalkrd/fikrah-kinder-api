<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Attachment extends BaseModel
{
    /** @use HasFactory<\Database\Factories\AttachmentFactory> */
    use HasFactory;

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'attachment_type',
        'file_path',
        'added_by',
    ];

    /**
     * Get the parent model (student, staff, etc.).
     */
    public function attachable()
    {
        return $this->morphTo(); // Uses 'attachable_type' and 'attachable_id'
    }

    /**
     * Get the user who uploaded the file.
     */
    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
