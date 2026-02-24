<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    /** @use HasFactory<\Database\Factories\WarehouseFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'item_name',
        'item_type',
        'category',
        'location',
        'status_id',
        'available_quantity',
        'price',
        'purchase_date',
        'staff_id',
        'school_id',
        'department_id',
        'added_by',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
