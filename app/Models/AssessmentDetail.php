<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssessmentDetail extends BaseModel
{
    /** @use HasFactory<\Database\Factories\AssessmentDetailFactory> */
    use HasFactory;

    protected $fillable = ['student_assessment_id', 'subject_id', 'status', 'note'];

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function studentAssessment()
    {
        return $this->belongsTo(StudentAssessment::class);
    }
}
