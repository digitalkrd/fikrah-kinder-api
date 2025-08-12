<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeedbackQuestion extends BaseModel
{
    /** @use HasFactory<\Database\Factories\FeedbackQuestionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'question',
        'type',
        'school_id',
    ];

    public function school()
    {
        return $this->belongsTo(School::class);
    }
}
