<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Models\AcademicContext;
use App\Models\StaffAttendance;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StaffAttendanceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffAttendanceFilters($user);

        $staffAttendances = StaffAttendance::query()
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'attachment',
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('title', 'like', "%$search%")
            )
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $filters) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId, $filters) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId)
                            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                                $query->where('semester_id', $filters['semester_id']);
                            });
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId)
                            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                                $query->where('semester_id', $filters['semester_id']);
                            });
                    }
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
            'title' => 'required|string|max:255|unique:staff_attendances,title',
            'date' => 'required|date',
            'attachment' => 'required|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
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
            return ApiResponseService::error([], 'you haven`t setup the academic structure yet.', 400);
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

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', Rule::unique('staff_attendances', 'title')->ignore($staffAttendance->id)],
            'date' => 'required|date',
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            // 'semester_id' => 'required|exists:semesters,id',
            // 'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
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

        return ApiResponseService::success([
            'staff_attendance' => $staffAttendance->fresh(),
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

        $staffAttendance->delete();

        return ApiResponseService::success(null, 'Staff Attendance deleted successfully');
    }

    private function getStaffAttendanceFilters(User $user): array
    {
        $isStudent = $user->role_id === RoleEnum::STUDENT->value;

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else if ($user->role_id !== RoleEnum::ADMIN->value) {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        } else {
            $isStudent = false;
            $departmentId = false;
            $schoolId = false;
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
