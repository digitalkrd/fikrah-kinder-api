<?php

namespace App\Http\Controllers\Api;

use App\Models\StudentActivity;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ActionLogService;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StudentActivityController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $studentIds = array_filter((array) $request->input('student_ids', []));
        $activityIds = array_filter((array) $request->input('activity_ids', []));
        $subjectIds = array_filter((array) $request->input('subject_ids', []));
        $schoolClassIds = array_filter((array) $request->input('school_class_ids', []));
        $locale = app()->getLocale();

        $activities = StudentActivity::query()
            ->with([
                'student:id,full_name,current_school_class_id',
                'activity:id,name',
                'subject:id,name',
                'schoolClass:id,name',
                'addedBy:id,name',
            ])
            ->when($search, function ($q) use ($search, $locale) {
                $q->where(function ($query) use ($search, $locale) {
                    $query->whereHas('student', fn($q) => $q->whereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]))
                        ->orWhereHas('activity', fn($q) => $q->where('name', 'like', "%$search%"))
                        ->orWhere('mark', 'like', "%$search%");
                });
            })
            ->when($studentIds, fn($q) => $q->whereIn('student_id', $studentIds))
            ->when($activityIds, fn($q) => $q->whereIn('activity_id', $activityIds))
            ->when($subjectIds, fn($q) => $q->whereIn('subject_id', $subjectIds))
            ->when($schoolClassIds, fn($q) => $q->whereIn('school_class_id', $schoolClassIds))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($activities, 'Student Activities fetched successfully');
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'activity_id' => 'required|exists:activities,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'mark' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        // Automatically fetch school_class_id from student.current_school_class_id
        $student = Student::findOrFail($data['student_id']);
        $data['school_class_id'] = $student->current_school_class_id;

        $activity = StudentActivity::create($data);

        return ApiResponseService::success($activity, 'Student Activity created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $activity = StudentActivity::with([
            'student:id,full_name,current_school_class_id',
            'activity:id,name',
            'subject:id,name',
            'schoolClass:id,name',
            'addedBy:id,name'
        ])->findOrFail($id);

        return ApiResponseService::success($activity, 'Student Activity retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id, ActionLogService $actionLogService)
    {
        $activity = StudentActivity::findOrFail($id);

        $oldData = $activity->toArray();

        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'activity_id' => 'required|exists:activities,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'mark' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        // Automatically fetch updated school_class_id from student.current_school_class_id
        $student = Student::findOrFail($data['student_id']);
        $data['school_class_id'] = $student->current_school_class_id;

        $activity->update($data);

        $actionLogService->log(
            oldData: $oldData,
            newData: $activity->fresh()->toArray(),
            action: 'update_student_activity',
            studentId: $activity->student_id,
            userId: $request->user()->id,
            note: 'Student activity updated from update method of student activity controller'
        );

        return ApiResponseService::success($activity, 'Student Activity updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id, ActionLogService $actionLogService)
    {
        $activity = StudentActivity::findOrFail($id);

        $oldData = $activity->toArray();

        $activity->delete();

        $actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_student_activity',
            studentId: $activity->student_id,
            userId: $request->user()->id,
            note: 'Student activity deleted from destroy method of student activity controller'
        );

        return ApiResponseService::success(null, 'Student Activity deleted successfully');
    }
}
