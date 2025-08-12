<?php

namespace App\Models;

use App\Enums\FeedbackAnswerEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentFeedback extends BaseModel
{
    /** @use HasFactory<\Database\Factories\StudentFeedbackFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'student_feedbacks';

    protected $fillable = [
        'student_id',
        'feedback_question_id',
        'feedback_answer',
        'staff_id',
        'academic_context_id',
    ];

    protected $casts = [
        'feedback_answer' => FeedbackAnswerEnum::class,
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function feedbackQuestion()
    {
        return $this->belongsTo(FeedbackQuestion::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function academicContext()
    {
        return $this->belongsTo(AcademicContext::class);
    }
}