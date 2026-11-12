<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Rules\UniqueRule;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Models\StaffAttendance;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Services\ActionLogService;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StaffAttendanceController extends Controller
{
    public function __construct(
        protected ActionLogService $actionLogService
    ) {}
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
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffAttendanceFilters($user);

        $staffAttendances = StaffAttendance::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'attachment',
            ])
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

        return ApiResponseService::success($staffAttendances, 'Staff attendances fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('staff_attendances', 'title', $request->user())],
            'date' => 'required|date',
            'attachment' => 'required|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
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

        $staffAttendance = StaffAttendance::create($data);

        $uploadedAttachment = FileUploadHelper::uploadAttachment(
            $attachment,
            'staff-attendances/attachments',
            $request->user()->id,
            'App\Models\StaffAttendance',
            $staffAttendance->id,
        );

        return ApiResponseService::success([
            'staff_attendance' => $staffAttendance,
            'attachment' => $uploadedAttachment,
        ], 'Staff attendance created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffAttendanceFilters($user);

        $staffAttendance = StaffAttendance::query()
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

        return ApiResponseService::success($staffAttendance, 'Staff attendance retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffAttendanceFilters($user);

        $staffAttendance = StaffAttendance::query()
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

        $oldData = $staffAttendance->toArray();

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('staff_attendances', 'title', $request->user())->ignore($staffAttendance->id)],
            'date' => 'required|date',
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            // 'semester_id' => 'required|exists:semesters,id',
            // 'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        //$department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // AcademicContext::query()
        //     ->where('id', $staffAttendance->academic_context_id)
        //     ->update([
        //         'school_id' => $department->school_id,
        //         'academic_year_id' => $department->academic_year_id,
        //         'department_id' => $data['department_id'],
        //         'semester_id' => $data['semester_id'],
        //     ]);

        $attachment = $data['attachment'] ?? null;
        $existingFile = $staffAttendance?->attachment->file_path;

        // $data = Arr::except($data, ['semester_id', 'department_id', 'attachment']);
        $data = Arr::except($data, ['attachment']);
        $staffAttendance->update($data);

        $updatedStaffAttendance = $staffAttendance->fresh();

        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'staff-attendances/attachments',
                $request->user()->id,
                'App\Models\StaffAttendance',
                $staffAttendance->id,
                $existingFile
            );
        }

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedStaffAttendance->toArray(),
            action: 'update_staff_attendance',
            studentId: null,
            userId: $user->id,
            note: 'Staff Attendance updated in update method from staff attendance controller'
        );

        return ApiResponseService::success([
            'staff_attendance' => $updatedStaffAttendance,
            'attachment' => $uploadedAttachment,
        ], 'Staff attendance updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffAttendanceFilters($user);

        $staffAttendance = StaffAttendance::query()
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

        $oldData = $staffAttendance->toArray();

        $staffAttendance->delete();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_staff_attendance',
            studentId: null,
            userId: $user->id,
            note: 'Staff Attendance deleted in destroy method from staff attendance controller'
        );

        return ApiResponseService::success(null, 'Staff Attendance deleted successfully');
    }

    private function getStaffAttendanceFilters(User $user): array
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
