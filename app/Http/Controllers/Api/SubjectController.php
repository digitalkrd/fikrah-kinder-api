<?php

namespace App\Http\Controllers\Api;

use App\Enums\SubjectTypeEnum;
use App\Helpers\UtilityHelper;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class SubjectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
            'department_id' => 'nullable|exists:departments,id',
            'subject_type' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();

        $subjects = Subject::query()
            ->with(['status:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->when(
                !empty($filters['department_id']) || !empty($filters['semester_id']),
                function ($query) use ($filters) {
                    $query->whereHas('academicContexts', function ($q) use ($filters) {
                        $q->where('subject_id', '!=', null); // This links subject to academic context

                        if (!empty($filters['department_id'])) {
                            $q->where('department_id', $filters['department_id']);
                        }

                        if (!empty($filters['semester_id'])) {
                            $q->where('semester_id', $filters['semester_id']);
                        }
                    });
                }
            )
            ->when(isset($filters['subject_type']) && $filters['subject_type'] == SubjectTypeEnum::THEORY->value, fn($q) => $q->whereNotNull('theory'))
            ->when(isset($filters['subject_type']) && $filters['subject_type'] == SubjectTypeEnum::PRACTICAL->value, fn($q) => $q->whereNotNull('practical'))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($subjects, 'Subjects fetched successfully');
    }

    public function getSubjectList(Request $request)
    {
        $user = $request->user();
        $isTeacher = UtilityHelper::isTeacher($user);
        $classSubjects = [];
        $subjectIds = [];
        if ($isTeacher) {
            $classSubjects = $user->staff?->classSubjects;
            $subjectIds = $classSubjects?->pluck('academicContext.subject_id')->filter()->unique()->toArray() ?? [];
        }
        $subjects = Subject::query()
            ->select('id', 'name')
            ->when($isTeacher, fn($q) => $q->whereIn('id', $subjectIds))
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($subjects, 'Subject list fetched successfully');
    }

    public function getSubjectTypes()
    {
        $subjectTypes = SubjectTypeEnum::values();

        return ApiResponseService::success($subjectTypes, 'Subject types fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:subjects,name',
            'credit' => 'nullable|numeric',
            'on_campus' => 'nullable|integer',
            'off_campus' => 'nullable|integer',
            'theory' => 'nullable|integer',
            'practical' => 'nullable|integer',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $subject = Subject::create($data);

        return ApiResponseService::success($subject, 'Subject created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $subject = Subject::with(['status:id,name', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($subject, 'Subject retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $subject = Subject::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('subjects', 'name')->ignore($subject->id)],
            'credit' => 'nullable|numeric',
            'on_campus' => 'nullable|integer',
            'off_campus' => 'nullable|integer',
            'theory' => 'nullable|integer',
            'practical' => 'nullable|integer',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $subject->update($validator->validated());

        return ApiResponseService::success($subject, 'Subject updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $subject = Subject::findOrFail($id);
        $subject->delete();

        return ApiResponseService::success(null, 'Subject deleted successfully');
    }
}
