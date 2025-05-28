<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Models\StudentAssessment;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StudentAssessmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $locale = app()->getLocale();

        $assessments = StudentAssessment::query()
            ->with([
                'school:id,name',
                'department:id,name',
                'student:id,full_name',
                'addedBy:id,name',
                'assessmentDetails.subject:id,name'
            ])
            ->when($search, function ($query) use ($search, $locale) {
                $query->where('id', 'like', "%$search%")
                    ->orWhereHas('student', fn($q) => $q->whereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]));
                //->orWhereHas('assessmentDetails.subject', fn($q3) => $q3->where('name', 'like', "%$search%"));
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($assessments, 'Student Assessments fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'required|exists:departments,id',
            'student_id' => 'required|exists:students,id',
            'date' => 'required|date',
            'assessments' => 'required|array|min:1',
            'assessments.*.subject_id' => 'required|exists:subjects,id',
            'assessments.*.status' => 'required|string|max:255',
            'assessments.*.note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $userId = $request->user()->id;

        $studentAssessment = StudentAssessment::create([
            'school_id' => $data['school_id'],
            'department_id' => $data['department_id'],
            'student_id' => $data['student_id'],
            'date' => $data['date'],
            'added_by' => $userId,
        ]);

        foreach ($data['assessments'] as $assessment) {
            $studentAssessment->assessmentDetails()->create([
                'subject_id' => $assessment['subject_id'],
                'status' => $assessment['status'],
                'note' => $assessment['note'] ?? null,
            ]);
        }

        return ApiResponseService::success($studentAssessment->load('assessmentDetails.subject:id,name'), 'Student assessments submitted successfully');
    }



    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $assessment = StudentAssessment::with([
            'school:id,name',
            'department:id,name',
            'student:id,full_name',
            'addedBy:id,name',
            'assessmentDetails.subject:id,name'
        ])->findOrFail($id);

        return ApiResponseService::success($assessment, 'Assessment retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'required|exists:departments,id',
            'student_id' => 'required|exists:students,id',
            'date' => 'required|date',
            'assessments' => 'required|array|min:1',
            'assessments.*.subject_id' => 'required|exists:subjects,id',
            'assessments.*.status' => 'required|string|max:255',
            'assessments.*.note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $userId = $request->user()->id;

        // Find the existing student assessment header
        $studentAssessment = StudentAssessment::findOrFail($id);

        // Update header fields
        $studentAssessment->update([
            'school_id' => $data['school_id'],
            'department_id' => $data['department_id'],
            'student_id' => $data['student_id'],
            'date' => $data['date'],
            'added_by' => $userId,
        ]);

        $subjectIdsInRequest = collect($data['assessments'])->pluck('subject_id')->toArray();

        // Delete assessment details not in the current request
        $studentAssessment->assessmentDetails()
            ->whereNotIn('subject_id', $subjectIdsInRequest)
            ->delete();

        // Update or create assessment details
        foreach ($data['assessments'] as $assessment) {
            $studentAssessment->assessmentDetails()->updateOrCreate(
                ['subject_id' => $assessment['subject_id']],
                [
                    'status' => $assessment['status'],
                    'note' => $assessment['note'] ?? null,
                ]
            );
        }

        return ApiResponseService::success($studentAssessment->load('assessmentDetails.subject:id,name'), 'Student assessments updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $assessment = StudentAssessment::findOrFail($id);

        $assessment->assessmentDetails()->delete();

        $assessment->delete();

        return ApiResponseService::success(null, 'Assessment deleted successfully');
    }
}
