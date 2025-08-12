<?php

namespace App\Http\Controllers\Api;

use App\Enums\FeedbackAnswerEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\FeedbackQuestion;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Enums\FeedbackQuestionTypeEnum;

class FeedbackQuestionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    public function getFeedBackAnswersList()
    {
        $feedbackAnswers = FeedbackAnswerEnum::values();

        return ApiResponseService::success($feedbackAnswers, 'Feedback answer list fetched successfully');
    }

    public function getStudentFeedbackQuestions(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $shifts = FeedbackQuestion::query()
            ->select('id', 'question', 'type')
            ->where('type', FeedbackQuestionTypeEnum::STUDENT->value)
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId)
                        ->orWhereNull('school_id');
                } else {
                    $query->whereIn('school_id', $schoolId)
                        ->orWhereNull('school_id');
                }
            })
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($shifts, 'feedback questions fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
