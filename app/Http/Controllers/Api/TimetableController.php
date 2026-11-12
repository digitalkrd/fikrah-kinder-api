<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Timetable;
use App\Rules\UniqueRule;
use App\Models\Department;
use Illuminate\Support\Arr;
use App\Enums\StaffTypeEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Enums\TimetableTypeEnum;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Support\Facades\Validator;

class TimetableController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'type' => ['nullable', new Enum(TimetableTypeEnum::class)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getTimetableFilters($user);
        $isStaffTeacher = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffTeacher = $staff->type === StaffTypeEnum::TEACHER->value;
        }

        $allowedTypes = TimetableTypeEnum::filteredValues($isStudent, $isStaffTeacher);
        // Extract just the IDs (values) from the result
        $allowedTypeIds = array_column($allowedTypes, 'id');
        if (!empty($filters['type']) && !in_array($filters['type'], $allowedTypeIds)) {
            return ApiResponseService::validation([
                'type' => [__('trans.invalid_timetable_type_for_user_role')]
            ], __('trans.validation_failed'));
        }


        $timetables = Timetable::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name'
            ])
            ->whereIn('type', $allowedTypeIds)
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
            ->when(!empty($filters['type']), function ($query) use ($filters) {
                $query->where('type', $filters['type']);
            })
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($timetables, 'Timetables fetched successfully');
    }

    public function getTimetableTypeList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $isStaffTeacher = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffTeacher = $staff->type === StaffTypeEnum::TEACHER->value;
        }

        $timetableTypes = TimetableTypeEnum::filteredValues($isStudent, $isStaffTeacher);

        return ApiResponseService::success($timetableTypes, 'Timetable types fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('timetables', 'title', $request->user())],
            'sort' => 'nullable|integer',
            'attachment' => 'required|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
            'type' => ['required', new Enum(TimetableTypeEnum::class)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // $academicContext = AcademicContext::create([
        //     'semester_id' => $data['semester_id'],
        //     'department_id' => $data['department_id'],
        //     'school_id' => $department->school_id,
        //     'academic_year_id' => $department->academic_year_id,
        // ]);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $data['department_id'])
            ->where('semester_id', $data['semester_id'])
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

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
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getTimetableFilters($user);

        $timetable = Timetable::query()
            ->with([
                'academicContext.academicYear:id,title',
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'attachment'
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

        return ApiResponseService::success($timetable, 'Timetable retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getTimetableFilters($user);

        $timetable = Timetable::query()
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
            'title' => ['required', 'string', 'max:255', UniqueRule::for('timetables', 'title', $request->user())->ignore($timetable->id)],
            'sort' => ['nullable', 'integer'],
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'type' => ['required', new Enum(TimetableTypeEnum::class)],
            // 'semester_id' => 'required|exists:semesters,id',
            // 'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        //$department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // AcademicContext::query()
        //     ->where('id', $timetable->academic_context_id)
        //     ->update([
        //         'school_id' => $department->school_id,
        //         'academic_year_id' => $department->academic_year_id,
        //         'department_id' => $data['department_id'],
        //         'semester_id' => $data['semester_id'],
        //     ]);

        $attachment = $data['attachment'] ?? null;
        $existingFile = $timetable?->attachment->file_path;

        //$data = Arr::except($data, ['semester_id', 'department_id', 'attachment']);
        $data = Arr::except($data, ['attachment']);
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
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getTimetableFilters($user);

        $timetable = Timetable::query()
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

        $timetable->delete();

        return ApiResponseService::success(null, 'Timetable deleted successfully');
    }

    private function getTimetableFilters(User $user): array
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
