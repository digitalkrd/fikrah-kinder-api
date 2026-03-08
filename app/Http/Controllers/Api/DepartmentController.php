<?php

namespace App\Http\Controllers\Api;

use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Enums\StatusEnum;
use App\Rules\UniqueRule;
use App\Models\Department;
use Illuminate\Support\Arr;
use App\Enums\StaffTypeEnum;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class DepartmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $departments = Department::query()
            ->with(['school:id,name', 'academicYear:id,title', 'addedBy:id,name', 'moduleAttachment'])
            ->withCount('departmentSchoolClassPrices')
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $isStaffAdmin) {
                if ($isStudent) {
                    $query->where('id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    if ($isStaffAdmin) {
                        $query->whereIn('school_id', $schoolId);
                    } else {
                        $query->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($departments, 'Departments fetched successfully');
    }

    public function getDepartmentList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'school_ids' => 'nullable|array',
            'school_ids.*' => 'integer|exists:schools,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $filters = $validator->validated();
        $isStaffAdmin = false;

        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $departments = Department::query()
            ->select('id', 'name')
            ->withCount('departmentSchoolClassPrices')
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $isStaffAdmin) {
                if ($isStudent) {
                    $query->where('id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    if ($isStaffAdmin) {
                        $query->whereIn('school_id', $schoolId);
                    } else {
                        $query->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->when(isset($filters['school_ids']), fn($q) => $q->whereIn('school_id', $filters['school_ids']))
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($departments, 'Department list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('departments', 'name', $request->user())],
            'school_id' => 'required|exists:schools,id',
            'module_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $academicYear = AcademicYear::query()
            ->when($schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('status_id', StatusEnum::ACTIVE->value)
            ->first();

        if (!$academicYear) {
            return ApiResponseService::error([], 'There isn`t any active academic year.', 400);
        }

        $data = $validator->validated();
        $attachment = $data['module_attachment'] ?? null;
        $data = Arr::except($data, ['module_attachment']);

        $data['added_by'] = $request->user()->id;
        $data['academic_year_id'] = $academicYear->id;

        $department = Department::create($data);

        $staff = Staff::where('user_id', $user->id)->first();
        if ($staff) {
            $staff->departments()->syncWithoutDetaching($department->id);
        }

        $academicContext = AcademicContext::create([
            'school_id' => $department->school_id,
            'academic_year_id' => $department->academic_year_id,
            'department_id' => $department->id,
        ]);

        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'departments/attachments',
                $request->user()->id,
                'App\Models\Department',
                $department->id,
            );
        }

        return ApiResponseService::success([
            'department' => $department,
            'attachment' => $uploadedAttachment,
        ], 'Department created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }
        $department = Department::query()
            ->with(['school:id,name', 'academicYear:id,title', 'addedBy:id,name', 'moduleAttachment'])
            ->withCount('departmentSchoolClassPrices')
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $isStaffAdmin) {
                if ($isStudent) {
                    $query->where('id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    if ($isStaffAdmin) {
                        $query->whereIn('school_id', $schoolId);
                    } else {
                        $query->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($department, 'Department retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $department = Department::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $isStaffAdmin) {
                if ($isStudent) {
                    $query->where('id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    if ($isStaffAdmin) {
                        $query->whereIn('school_id', $schoolId);
                    } else {
                        $query->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('departments', 'name', $request->user())->ignore($department->id)],
            // 'school_id' => 'required|exists:schools,id',
            // 'academic_year_id' => 'required|exists:academic_years,id',
            'module_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $attachment = $data['module_attachment'] ?? null;
        $existingFile = $department?->moduleAttachment?->file_path;

        $data = Arr::except($data, ['module_attachment']);

        $department->update($data);

        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'departments/attachments',
                $request->user()->id,
                'App\Models\Department',
                $department->id,
                $existingFile
            );
        }

        return ApiResponseService::success([
            'department' => $department->fresh(),
            'attachment' => $uploadedAttachment,
        ], 'Department updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $department = Department::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $isStaffAdmin) {
                if ($isStudent) {
                    $query->where('id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    if ($isStaffAdmin) {
                        $query->whereIn('school_id', $schoolId);
                    } else {
                        $query->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->findOrFail($id);

        // Check if any student is assigned to this department
        $studentsCount = Student::where('department_id', $department->id)->count();

        // Check if any staff is assigned via pivot table
        $staffCount = DB::table('department_staff')->where('department_id', $department->id)->count();

        if ($studentsCount > 0 || $staffCount > 0) {
            return ApiResponseService::error(
                [],
                'Cannot delete department: it is assigned to students or staff.',
                400
            );
        }
        $department->delete();

        return ApiResponseService::success(null, 'Department deleted successfully');
    }
}
