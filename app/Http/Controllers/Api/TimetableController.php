<?php

namespace App\Http\Controllers\Api;

use App\Models\Timetable;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class TimetableController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $timetables = Timetable::query()
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name'
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('title', 'like', "%$search%")
            )
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($timetables, 'Timetables fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:timetables,title',
            'sort' => 'required|integer|unique:timetables,sort',
            'attachment' => 'required|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        $academicContext = AcademicContext::create([
            'semester_id' => $data['semester_id'],
            'department_id' => $data['department_id'],
            'school_id' => $department->school_id,
            'academic_year_id' => $department->academic_year_id,
        ]);

        $attachment = $data['attachment'] ?? null;

        $data = Arr::except($data, ['semester_id', 'department_id', 'attachment']);
        $data['added_by'] = $request->user()->id;
        $data['academic_context_id'] = $academicContext->id;

        $timetable = Timetable::create($data);

        $uploadedAttachment = FileUploadHelper::uploadAttachment(
            $attachment,
            'timetables/attachments',
            $request->user()->id,
            'App\Models\Timetable',
            $timetable->id,
        );

        return ApiResponseService::success([
            'timetable' => $timetable,
            'attachment' => $uploadedAttachment,
        ], 'Timetable created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $timetable = Timetable::with([
            'academicContext.academicYear:id,title',
            'academicContext.school:id,name',
            'academicContext.department:id,name',
            'academicContext.semester:id,name',
            'addedBy:id,name',
            'attachment'
        ])->findOrFail($id);

        return ApiResponseService::success($timetable, 'Timetable retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $timetable = Timetable::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', Rule::unique('timetables', 'title')->ignore($timetable->id)],
            'sort' => ['required', 'integer', Rule::unique('timetables', 'sort')->ignore($timetable->id)],
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        AcademicContext::query()
            ->where('id', $timetable->academic_context_id)
            ->update([
                'school_id' => $department->school_id,
                'academic_year_id' => $department->academic_year_id,
                'department_id' => $data['department_id'],
                'semester_id' => $data['semester_id'],
            ]);

        $attachment = $data['attachment'] ?? null;
        $existingFile = $timetable?->attachment->file_path;

        $data = Arr::except($data, ['semester_id', 'department_id', 'attachment']);
        $timetable->update($data);

        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'timetables/attachments',
                $request->user()->id,
                'App\Models\Timetable',
                $timetable->id,
                $existingFile
            );
        }

        return ApiResponseService::success([
            'timetable' => $timetable->fresh(),
            'attachment' => $uploadedAttachment,
        ], 'Timetable updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $timetable = Timetable::findOrFail($id);
        $timetable->delete();

        return ApiResponseService::success(null, 'Timetable deleted successfully');
    }
}
