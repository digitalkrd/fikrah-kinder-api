<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Homework;
use App\Enums\StatusEnum;
use App\Rules\UniqueRule;
use App\Models\Department;
use App\Models\SchoolClass;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class HomeworkController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'semester_id' => 'nullable|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homeworks = Homework::query()
            ->when($isStudent, fn ($query) => $query->notPastDue())
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->with(['academicContext.semester:id,name', 'academicContext.department:id,name', 'academicContext.schoolClass:id,name', 'academicContext.section:id,name', 'academicContext.subject:id,name', 'status:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(title) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('semester_id', $filters['semester_id']);
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($homeworks, 'homeworks fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:1000', UniqueRule::for('homeworks', 'title', $request->user())],
            'department_id' => 'required|exists:departments,id',
            'semester_id' => 'required|exists:semesters,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'subject_id' => 'required|exists:subjects,id',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:8000',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'mark' => 'required|numeric',
            'description' => 'nullable|string',
            'link' => 'nullable|string',
            'study_liaison' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $attachments = $data['attachments'] ?? [];

        $schoolClass = SchoolClass::findOrFail($data['school_class_id']);

        if ($schoolClass->department_id != $data['department_id']) {
            return ApiResponseService::error([], 'Selected class is invalid for the selected department', 400);
        }

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // $academicContext = AcademicContext::create([
        //     'school_id' => $department->school_id,
        //     'academic_year_id' => $department->academic_year_id,
        //     'department_id' => $data['department_id'],
        //     'semester_id' => $data['semester_id'],
        //     'school_class_id' => $data['school_class_id'],
        //     'section_id' => $data['section_id'],
        //     'subject_id' => $data['subject_id'],
        // ]);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $data['department_id'])
            ->where('semester_id', $data['semester_id'])
            ->where('school_class_id', $data['school_class_id'])
            ->where('section_id', $data['section_id'])
            ->where('subject_id', $data['subject_id'])
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        $data = Arr::except($data, ['school_class_id', 'section_id', 'subject_id', 'department_id', 'attachments']);
        $data['added_by'] = $user->id;
        $data['academic_context_id'] = $academicContext->id;
        $isTeacher = UtilityHelper::isTeacher($user);
        // $data['status_id'] = $isTeacher ? StatusEnum::PENDING->value : StatusEnum::APPROVED;
        $data['status_id'] = StatusEnum::APPROVED;

        $homework = Homework::create($data);

        $uploadedAttachments = [];

        if (!empty($attachments)) {
            $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                $attachments,
                'homeworks/attachments',
                $request->user()->id,
                'App\Models\Homework',
                $homework->id,
            );
        }

        return ApiResponseService::success([
            'homework' => $homework,
            'attachments' => $uploadedAttachments,
        ], 'Homework created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homework = Homework::query()
            ->when($isStudent, fn ($query) => $query->notPastDue())
            ->with([
                'academicContext.academicYear:id,title',
                'academicContext.semester:id,name',
                'academicContext.department:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'status:id,name',
                'addedBy:id,name',
                'attachments',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        return ApiResponseService::success($homework, 'Homework retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homework = Homework::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:1000', UniqueRule::for('homeworks', 'title', $request->user())->ignore($homework->id)],
            // 'department_id' => 'required|exists:departments,id',
            // 'semester_id' => 'required|exists:semesters,id',
            // 'school_class_id' => 'required|exists:school_classes,id',
            // 'section_id' => 'required|exists:sections,id',
            // 'subject_id' => 'required|exists:subjects,id',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:8000',
            'old_attachments' => 'nullable|array',
            'old_attachments.*' => 'integer|exists:attachments,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'mark' => 'required|numeric',
            'description' => 'nullable|string',
            'link' => 'nullable|string',
            'study_liaison' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $attachments = $data['attachments'] ?? [];
        $keptIds = $request->input('old_attachments', []);
        $existingFiles = $homework?->attachments->whereNotIn('id', $keptIds)->pluck('file_path')->toArray();

        //$department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // AcademicContext::query()
        //     ->where('id', $homework->academic_context_id)
        //     ->update([
        //         'school_id' => $department->school_id,
        //         'academic_year_id' => $department->academic_year_id,
        //         'department_id' => $data['department_id'],
        //         'semester_id' => $data['semester_id'],
        //         'school_class_id' => $data['school_class_id'],
        //         'section_id' => $data['section_id'],
        //         'subject_id' => $data['subject_id'],
        //     ]);

        //$data = Arr::except($data, ['school_class_id', 'section_id', 'subject_id', 'department_id']);
        $data = Arr::except($data, ['attachments']);

        $homework->update($data);

         if (empty($attachments) && !empty($existingFiles)) {
            FileUploadHelper::deleteAttachments($existingFiles);
        }

        $uploadedAttachments = [];

        if (!empty($attachments)) {
            $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                $attachments,
                'homeworks/attachments',
                $request->user()->id,
                'App\Models\Homework',
                $homework->id,
                $existingFiles
            );
        }

        return ApiResponseService::success([
            'homework' => $homework,
            'attachments' => $uploadedAttachments,
        ], 'Homework updated successfully');
    }

    public function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'homework_id' => 'required|exists:homeworks,id',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $homework = Homework::find($request->homework_id);

        if (in_array($homework->status_id, [StatusEnum::APPROVED->value, StatusEnum::REJECTED->value])) {
            return ApiResponseService::validation([
                'status_id' => ['Cannot update status. Homework already approved or rejected.']
            ], __('trans.validation_failed'));
        }

        if (!in_array($request->status_id, [StatusEnum::APPROVED->value, StatusEnum::REJECTED->value, StatusEnum::PENDING->value])) {
            return ApiResponseService::validation([
                'status_id' => ['Invalid status. Only approved, rejected, or pending are allowed.']
            ], __('trans.validation_failed'));
        }

        $homework->update(['status_id' => $request->status_id]);

        return ApiResponseService::success($homework, 'Homework status updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homework = Homework::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        $homework->delete();

        return ApiResponseService::success(null, 'Homework deleted successfully');
    }

    private function getHomeworkFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
