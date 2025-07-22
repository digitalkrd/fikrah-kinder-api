<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AssessmentDetail extends BaseModel
{
    /** @use HasFactory<\Database\Factories\AssessmentDetailFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['student_assessment_id', 'subject_id', 'status', 'note'];

    protected $hidden = [
        'deleted_at',
    ];

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function studentAssessment()
    {
        return $this->belongsTo(StudentAssessment::class);
    }
}
