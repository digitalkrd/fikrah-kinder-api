<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Enums\RoleTypeEnum;
use App\Rules\RoleTypeRule;
use Illuminate\Support\Arr;
use App\Enums\StaffTypeEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Services\StaffService;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Support\Facades\Validator;

class StaffController extends Controller
{
    public function __construct(protected StaffService $staffService) {}
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'nullable|exists:roles,id',
        ]);

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);
        $filters = $validator->validated();

        $staffs = Staff::query()
            ->with([
                'user:id,name,phone_number,email,role_id',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                'addedBy:id,name'
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('full_name', 'like', "%$search%")
                    ->orWhere('type', 'like', "%$search%")
            )
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->where('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->where('school_id', $schoolId);
                    });
                } else {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                }
            })
            ->when(!empty($filters['role_id']), function ($query) use ($filters) {
                $query->whereHas('user', function ($q) use ($filters) {
                    $q->where('role_id', $filters['role_id']);
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($staffs, 'Staffs fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // User fields
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone_number' => 'required|string|max:20|unique:users,phone_number',
            'role_id' => ['required', 'exists:roles,id', new RoleTypeRule([RoleTypeEnum::STAFF->value, RoleTypeEnum::TEACHER->value])],
            'password' => 'required|string|min:8',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:5120',

            // Staff fields
            'full_name' => 'required|string|max:255',
            'gender' => 'required|in:male,female,other',
            'start_date' => 'required|date',
            'birth_date' => 'required|date|before:today',
            'address' => 'required|string|max:500',
            'marital_status' => 'required|string',
            'status_id' => 'required|exists:statuses,id',
            //'salary' => 'required|numeric|min:0',
            'type' => ['required', new Enum(StaffTypeEnum::class)],
            'employment_type' => 'nullable|string|max:100',
            'certificate' => 'nullable|string|max:255',
            'specialty' => 'nullable|string|max:255',
            'nationality' => 'required|string|max:100',
            'blood_group' => 'required|string|max:5',
            'basic_salary' => 'nullable|numeric',
            'extra_salary' => 'nullable|numeric',
            'per_subject_price' => 'nullable|numeric',
            'has_social_security' => 'nullable|boolean',
            'contract_salary_type' => 'nullable|string',
            'monthly_working_hour' => 'nullable|numeric',
            'per_section_price' => 'nullable|numeric',
            'total_subjects' => 'nullable|integer',
            'total_sections' => 'nullable|integer',
            'school_ids' => 'required|array|min:1',
            'school_ids.*' => 'exists:schools,id',
            'department_ids' => 'required|array|min:1',
            'department_ids.*' => 'exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $schoolIds = $data['school_ids'];
        $departmentIds = $data['department_ids'];

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'],
            'role_id' => $data['role_id'],
            'password' => Hash::make($data['password']),
        ]);

        $attachments = $data['attachments'] ?? [];

        $data = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'school_ids', 'department_ids', 'attachments']);

        $data['user_id'] = $user->id;
        $data['added_by'] = $request->user()->id;

        $staff = Staff::create($data);

        $uploadedAttachments = [];

        if (!empty($attachments)) {

            $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                $attachments,
                'staffs/attachments',
                $request->user()->id,
                'App\Models\Staff',
                $staff->id,
            );
        }

        $staff->schools()->sync($schoolIds);
        $staff->departments()->sync($departmentIds);

        return ApiResponseService::success([
            'staff' => $staff,
            'attachments' => $uploadedAttachments,
        ], 'Staff and user created successfully');
    }


    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);

        $staff = Staff::query()
            ->with([
                'user:id,name,phone_number,email,role_id',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                'addedBy:id,name',
                'classSubjects.academicContext.schoolClass:id,name',
                'classSubjects.academicContext.section:id,name',
                'classSubjects.academicContext.subject:id,name',
                'classSubjects.academicContext.school:id,name',
                'classSubjects.academicContext.academicYear:id,title',
                'classSubjects.academicContext.department:id,name',
                'attachments',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->where('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->where('school_id', $schoolId);
                    });
                } else {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($staff, 'Staff retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */

    public function update(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);

        $staff = Staff::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->where('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->where('school_id', $schoolId);
                    });
                } else {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                }
            })
            ->findOrFail($id);

        $user = $staff->user;

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone_number' => ['required', 'string', 'max:20', Rule::unique('users', 'phone_number')->ignore($user->id)],
            'role_id' => ['required', 'exists:roles,id', new RoleTypeRule([RoleTypeEnum::STAFF->value, RoleTypeEnum::TEACHER->value])],
            'password' => 'nullable|string|min:8',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:5120',
            // Staff fields
            'full_name' => 'required|string|max:255',
            'gender' => 'required|in:male,female,other',
            'start_date' => 'required|date',
            'birth_date' => 'required|date|before:today',
            'address' => 'required|string|max:500',
            'marital_status' => 'required|string',
            'status_id' => 'required|exists:statuses,id',
            //'salary' => 'required|numeric|min:0',
            'type' => ['required', new Enum(StaffTypeEnum::class)],
            'employment_type' => 'nullable|string|max:100',
            'certificate' => 'nullable|string|max:255',
            'specialty' => 'nullable|string|max:255',
            'nationality' => 'required|string|max:100',
            'blood_group' => 'required|string|max:5',
            'basic_salary' => 'nullable|numeric',
            'extra_salary' => 'nullable|numeric',
            'per_subject_price' => 'nullable|numeric',
            'has_social_security' => 'nullable|boolean',
            'contract_salary_type' => 'nullable|string',
            'monthly_working_hour' => 'nullable|numeric',
            'per_section_price' => 'nullable|numeric',
            'total_subjects' => 'nullable|integer',
            'total_sections' => 'nullable|integer',
            'school_ids' => 'required|array|min:1',
            'school_ids.*' => 'exists:schools,id',
            'department_ids' => 'required|array|min:1',
            'department_ids.*' => 'exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $departmentIds = $data['department_ids'];
        $schoolIds = $data['school_ids'];

        $userData = Arr::only($data, ['name', 'email', 'phone_number', 'role_id']);
        if (!empty($data['password'])) {
            $userData['password'] = Hash::make($data['password']);
        }

        if (!empty($userData)) {
            $user->update($userData);
        }

        $attachments = $data['attachments'] ?? [];
        $existingFiles = $staff?->attachments->pluck('file_path')->toArray();

        $staffData = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'school_ids', 'department_ids', 'attachments']);
        $staff->update($staffData);

        $uploadedAttachments = [];

        if (!empty($attachments)) {
            $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                $attachments,
                'staffs/attachments',
                $request->user()->id,
                'App\Models\Staff',
                $staff->id,
                $existingFiles
            );
        }

        $staff->schools()->sync($schoolIds);
        $staff->departments()->sync($departmentIds);

        return ApiResponseService::success($staff->fresh(), 'Staff updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);

        $staff = Staff::query()
            ->with('user')
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->where('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->where('school_id', $schoolId);
                    });
                } else {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                }
            })
            ->findOrFail($id);

        $user = $staff->user;

        $staff->delete();

        if ($user) {
            $user->delete();
        }

        return ApiResponseService::success(null, 'Staff deleted successfully');
    }

    public function assignClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'required|exists:departments,id',
            'staffs' => 'required|array|min:1',
            'staffs.*.staff_id' => 'required|exists:staffs,id',
            'staffs.*.school_class_ids' => 'required|array|min:1',
            'staffs.*.school_class_ids.*' => 'required|exists:school_classes,id',
            'staffs.*.section_ids' => 'required|array|min:1',
            'staffs.*.section_ids.*' => 'required|exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $filters = [
            'department_id' => $data['department_id'],
        ];

        $this->staffService->assignStaffsToClasses(
            $data['staffs'],
            $filters,
            $request->user()->id
        );

        return ApiResponseService::success([], 'Staffs assigned to class successfully.');
    }

    public function assignSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
            'staffs' => 'required|array|min:1',
            'staffs.*.staff_id' => 'required|exists:staffs,id',
            'staffs.*.subject_ids' => 'required|array|min:1',
            'staffs.*.subject_ids.*' => 'required|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $filters = [
            'semester_id' => $data['semester_id'],
            'department_id' => $data['department_id'],
        ];

        $this->staffService->assignStaffsToSubjects(
            $data['staffs'],
            $filters,
            $request->user()->id
        );

        return ApiResponseService::success([], 'Staffs assigned to subjects successfully.');
    }


    public function assignToClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_ids' => 'required|array|min:1',
            'staff_ids.*' => 'exists:staffs,id',
            'school_class_ids' => 'required|array|min:1',
            'school_class_ids.*' => 'required|exists:school_classes,id',
            'section_ids' => 'required|array|min:1',
            'section_ids.*' => 'exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->staffService->assignStaffToClasses(
            $data['staff_ids'],
            $data['school_class_ids'],
            $data['section_ids'],
            $request->user()->id
        );

        return ApiResponseService::success([], 'Staff assigned to class successfully.');
    }

    public function assignToSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_ids' => 'required|array|min:1',
            'staff_ids.*' => 'exists:staffs,id',
            'subject_ids' => 'required|array|min:1',
            'subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->staffService->assignStaffToSubjects(
            $data['staff_ids'],
            $data['subject_ids'],
            $request->user()->id
        );

        return ApiResponseService::success([], 'Subjects assigned to staff successfully.');
    }

    public function removeClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_ids' => 'required|array|min:1',
            'staff_ids.*' => 'required|exists:staffs,id',
            'school_class_ids' => 'required|array|min:1',
            'school_class_ids.*' => 'required|exists:school_classes,id',
            'section_ids' => 'required|array|min:1',
            'section_ids.*' => 'exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->staffService->removeClassesFromStaff(
            $data['staff_ids'],
            $data['school_class_ids'],
            $data['section_ids']
        );

        return ApiResponseService::success([], 'Classes removed from staff successfully.');
    }

    public function removeSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_ids' => 'required|array|min:1',
            'staff_ids.*' => 'exists:staffs,id',
            'subject_ids' => 'required|array|min:1',
            'subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->staffService->removeSubjectsFromStaff(
            $data['staff_ids'],
            $data['subject_ids']
        );

        return ApiResponseService::success([], 'Subjects removed from staff successfully.');
    }

    private function getStaffFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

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
