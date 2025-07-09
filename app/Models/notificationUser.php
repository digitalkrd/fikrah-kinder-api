<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class notificationUser extends BaseModel
{
    /** @use HasFactory<\Database\Factories\NotificationUserFactory> */
    use HasFactory;

    protected $fillable = [
        'notification_id',
        'user_id',
        'is_seen',
        'added_by',
    ];

    public function notifications()
    {
        return $this->belongsToMany(Notification::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
