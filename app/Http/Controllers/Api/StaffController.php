<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Setting;
use App\Enums\StatusEnum;
use App\Enums\RoleTypeEnum;
use App\Rules\RoleTypeRule;
use Illuminate\Support\Arr;
use App\Enums\StaffTypeEnum;
use Illuminate\Http\Request;
use App\Enums\CertificateEnum;
use App\Helpers\UtilityHelper;
use App\Services\StaffService;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Services\ActionLogService;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Support\Facades\Validator;

class StaffController extends Controller
{
    public function __construct(
        protected StaffService $staffService,
        protected ActionLogService $actionLogService
    ) {}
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
            ->excludeSuperAdmin()
            ->with([
                'user:id,name,phone_number,email,role_id',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                'addedBy:id,name'
            ])
            ->when($search, function ($q) use ($search) {

                $searchTerm = strtolower($search);

                $q->where(function ($inner) use ($searchTerm) {
                    $inner->where('id', 'like', "%$searchTerm%")
                        ->orWhereRaw('LOWER(full_name) LIKE ?', ["%$searchTerm%"])
                        ->orWhereRaw('LOWER(type) LIKE ?', ["%$searchTerm%"]);
                });
            })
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

        $settings = Setting::select('key', 'value')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->get()
            ->pluck('value', 'key');

        $staffs->getCollection()->transform(function ($staff) use ($settings) {

            $isBolognaStaff = UtilityHelper::isBolognaStaff($staff);
            $certificate = strtolower($staff->certificate ?? '');

            $settingKey = match ($certificate) {
                'diploma' => 'diploma_per_hour_price',
                'bachelor' => 'bachelor_per_hour_price',
                'master' => 'master_per_hour_price',
                'phd' => 'phd_per_hour_price',
                default => null,
            };

            $staff->per_hour_price = $settingKey && isset($settings[$settingKey]) ? (float) $settings[$settingKey] : 0;
            $staff->is_bologna = $isBolognaStaff;
            return $staff;
        });


        return ApiResponseService::success($staffs, 'Staffs fetched successfully');
    }

    public function getHrDetailsStaffList(Request $request)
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
            ->excludeSuperAdmin()
            ->with([
                'user:id,name,phone_number,email,role_id',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                'addedBy:id,name'
            ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('id', 'like', "%$search%")
                        ->orWhere('full_name', 'like', "%$search%")
                        ->orWhere('type', 'like', "%$search%");
                });
            })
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
            ->where('status_id', StatusEnum::ACTIVE->value)
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $settings = Setting::select('key', 'value')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->get()
            ->pluck('value', 'key');

        $staffs->getCollection()->transform(function ($staff) use ($settings) {

            $isBolognaStaff = UtilityHelper::isBolognaStaff($staff);
            $certificate = strtolower($staff->certificate ?? '');

            $settingKey = match ($certificate) {
                'diploma' => 'diploma_per_hour_price',
                'bachelor' => 'bachelor_per_hour_price',
                'master' => 'master_per_hour_price',
                'phd' => 'phd_per_hour_price',
                default => null,
            };

            $staff->per_hour_price = $settingKey && isset($settings[$settingKey]) ? (float) $settings[$settingKey] : 0;
            $staff->is_bologna = $isBolognaStaff;
            return $staff;
        });

        $staffSummary = [
            'total_staff' => $staffs->count(),
            'total_basic_salary' => $staffs->sum('basic_salary'),
            'total_extra_salary' => $staffs->sum('extra_salary'),
            'total_all_salary' => $staffs->sum('total_salary'),
        ];

        return ApiResponseService::success([
            'staffs' => $staffs,
            'staff_summary' => $staffSummary,
        ], 'Staffs fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // User fields
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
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
            'marital_status' => 'nullable|string',
            'status_id' => 'required|exists:statuses,id',
            //'salary' => 'required|numeric|min:0',
            'type' => ['required', new Enum(StaffTypeEnum::class)],
            'certificate' => 'required|string|max:255|in:diploma,bachelor,master,phd',
            'specialty' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:5',
            'school_ids' => 'required|array|min:1',
            'school_ids.*' => 'exists:schools,id',
            'department_ids' => 'required|array|min:1',
            'department_ids.*' => 'exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $schoolIds = $data['school_ids'];
        $departmentIds = $data['department_ids'];

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone_number' => $data['phone_number'],
            'role_id' => $data['role_id'],
            'password' => Hash::make($data['password']),
            'plain_password' => $data['password'],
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

    public function getAccountantList(Request $request)
    {
        $permissionName = ['add student fee transaction'];

        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);

        $staffs = Staff::query()
            ->select('id', 'full_name', 'user_id')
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
            ->whereHas('user.role.permissions', function ($q) use ($permissionName) {
                $q->whereIn('name', [$permissionName]);
            })
            ->orderByDesc('id')
            ->get();

        return ApiResponseService::success($staffs, 'Accountants fetched successfully');
    }


    public function getStaffList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'nullable|exists:roles,id',
        ]);

        $search = $request->get('search');
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);
        $filters = $validator->validated();

        $staffs = Staff::query()
            ->select('id', 'full_name', 'user_id', 'type', 'status_id')
            ->excludeSuperAdmin()
            ->with([
                // 'schools:id,name',
                // 'departments:id,name',
                'status:id,name',
            ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('id', 'like', "%$search%")
                        ->orWhere('full_name', 'like', "%$search%")
                        ->orWhere('type', 'like', "%$search%");
                });
            })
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
            ->get();


        return ApiResponseService::success($staffs, 'Staff list fetched successfully');
    }


    public function getCertificates()
    {
        $certificates = CertificateEnum::values();

        return ApiResponseService::success($certificates, 'Certificates fetched successfully');
    }

    public function getStaffTypeList()
    {
        $staffTypes = StaffTypeEnum::values();

        return ApiResponseService::success($staffTypes, 'Staff types fetched successfully');
    }

    public function updateHrDetails(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'employment_type' => 'nullable|string|max:100|in:permanent,contract,lecturer,special_contract,observer',
            'basic_salary' => 'nullable|numeric',
            'extra_salary' => 'nullable|numeric',
            'contract_salary' => 'nullable|numeric',
            'per_subject_price' => 'nullable|numeric',
            'per_hour_price' => 'nullable|numeric',
            'per_section_price' => 'nullable|numeric',
            'has_social_security' => 'nullable|boolean',
            'contract_salary_type' => 'nullable|string|in:subject,hour,section',
            'monthly_working_hour' => 'nullable|numeric',
            'total_subjects' => 'nullable|integer',
            'total_sections' => 'nullable|integer',
            'total_working_days' => 'nullable|integer',
            'leave_request_balance' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);
        [$isStudent,  $departmentIdFilter, $schoolIdFilter] = $this->getStaffFilters($user);

        $staff = Staff::query()
            ->excludeSuperAdmin()
            ->when($departmentIdFilter && $schoolIdFilter, function ($query) use ($isStudent, $departmentIdFilter, $schoolIdFilter) {
                if ($isStudent) {
                    $query->whereHas('departments', function ($q) use ($departmentIdFilter) {
                        $q->where('department_id', $departmentIdFilter);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolIdFilter) {
                        $q->where('school_id', $schoolIdFilter);
                    });
                } else {
                    $query->whereHas('departments', function ($q) use ($departmentIdFilter) {
                        $q->whereIn('department_id', $departmentIdFilter);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolIdFilter) {
                        $q->whereIn('school_id', $schoolIdFilter);
                    });
                }
            })
            ->where('status_id', StatusEnum::ACTIVE->value)
            ->findOrFail($id);

        $oldData = $staff->toArray();

        $employmentType = $data['employment_type'] ?? null;
        $basic = $data['basic_salary'] ?? 0;
        $extra = $data['extra_salary'] ?? 0;
        $contractSalary = $data['contract_salary'] ?? 0;
        $hasSocial = $data['has_social_security'] ?? false;
        $contractSalaryType = $data['contract_salary_type'] ?? null;

        $totalSalary = 0;
        // Permanent staff
        if ($employmentType === 'permanent') {
            $totalSalary = $basic + $extra;

            if ($hasSocial) {
                $socialPercentage = (float) Setting::where('key', 'social_security_percentage')->where('school_id', $schoolId)->value('value');
                $socialDeduction = ($socialPercentage > 0) ? ($basic * ($socialPercentage / 100)) : 0;
                $totalSalary -= $socialDeduction;
            }

            // Clear unrelated salary fields
            $data['contract_salary'] = 0;
            $data['total_working_days'] = 0;
            $data['per_day_price'] = 0;
            $data['total_subjects'] = 0;
            $data['per_subject_price'] = 0;
            $data['total_sections'] = 0;
            $data['per_section_price'] = 0;
            $data['monthly_working_hour'] = 0;
            $data['per_hour_price'] = 0;

            // Special Contract staff
        } elseif ($employmentType === 'special_contract') {
            $totalDays = $data['total_working_days'] ?? 0;
            $perDayPrice = ($totalDays > 0) ? ($contractSalary / $totalDays) : 0;
            $totalSalary = $perDayPrice * $totalDays;
            $data['per_day_price'] = $perDayPrice;

            // Clear unrelated salary fields
            $data['basic_salary'] = 0;
            $data['extra_salary'] = 0;
            $data['total_subjects'] = 0;
            $data['per_subject_price'] = 0;
            $data['total_sections'] = 0;
            $data['per_section_price'] = 0;
            $data['monthly_working_hour'] = 0;
            $data['per_hour_price'] = 0;
            $data['has_social_security'] = false;
            // Other types with subject/hour/section based salary
        } else {

            $data['basic_salary'] = 0;
            $data['extra_salary'] = 0;
            $data['contract_salary'] = 0;
            $data['total_working_days'] = 0;
            $data['per_day_price'] = 0;
            $data['has_social_security'] = false;

            switch ($contractSalaryType) {
                case 'subject':
                    $totalSubjects = $data['total_subjects'] ?? 0;
                    $perSubjectPrice = $data['per_subject_price'] ?? 0;
                    $totalSalary = $totalSubjects * $perSubjectPrice;

                    $data['total_sections'] = 0;
                    $data['per_section_price'] = 0;
                    $data['monthly_working_hour'] = 0;
                    $data['per_hour_price'] = 0;
                    break;

                case 'section':
                    $totalSections = $data['total_sections'] ?? 0;
                    $perSectionPrice = $data['per_section_price'] ?? 0;
                    $totalSalary = $totalSections * $perSectionPrice;

                    $data['total_subjects'] = 0;
                    $data['per_subject_price'] = 0;
                    $data['monthly_working_hour'] = 0;
                    $data['per_hour_price'] = 0;
                    break;

                case 'hour':
                    $monthlyHours = $data['monthly_working_hour'] ?? 0;
                    $perHourPrice = $data['per_hour_price'] ?? 0;
                    $totalSalary = $monthlyHours * $perHourPrice;

                    $data['total_subjects'] = 0;
                    $data['per_subject_price'] = 0;
                    $data['total_sections'] = 0;
                    $data['per_section_price'] = 0;
                    break;
            }
        }

        $newBalance = $data['leave_request_balance'] ?? 0;
        // fetch old balances from the database (before update)
        $oldBalance = $staff->leave_request_balance;
        $oldRemaining = $staff->remaining_leave_request_balance;
        $diff = $newBalance - $oldBalance;
        $newRemaining = $oldRemaining + $diff;
        $data['total_salary'] = $totalSalary;
        $data['remaining_leave_request_balance'] = $newRemaining;
        $staff->update($data);

        $updatedStaff = $staff->fresh();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedStaff->toArray(),
            action: 'update_staff_hr_details',
            studentId: null,
            userId: $user->id,
            note: 'Staff Hr details updated in update hr details from staff controller'
        );

        return ApiResponseService::success($updatedStaff, 'Staff HR details updated successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $yearFilters = $request->validate(['academic_year_id' => 'nullable|integer|exists:academic_years,id']);

        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);
        [$currentDepartmentId, $currentSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $staff = Staff::query()
            ->excludeSuperAdmin()
            ->with([
                'user:id,name,phone_number,email,role_id,plain_password',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                'addedBy:id,name',
                'classSubjects' => function ($query) use ($schoolId, $yearFilters) {
                    AcademicYearScope::apply($query, $yearFilters['academic_year_id'] ?? null);
                    $query->whereHas('academicContext', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                },
                'classSubjects.academicContext.schoolClass:id,name',
                'classSubjects.academicContext.section:id,name',
                'classSubjects.academicContext.subject:id,name',
                'classSubjects.academicContext.school:id,name',
                'classSubjects.academicContext.academicYear:id,title',
                'classSubjects.academicContext.department:id,name',
                'classSubjects.academicContext.semester:id,name',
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

        if ($staff->user) {
            $staff->user->makeVisible('plain_password');
        }

        $isBolognaStaff = UtilityHelper::isBolognaStaff($staff);
        $certificate = strtolower($staff->certificate ?? '');

        $settingKey = match ($certificate) {
            'diploma' => 'diploma_per_hour_price',
            'bachelor' => 'bachelor_per_hour_price',
            'master' => 'master_per_hour_price',
            'phd' => 'phd_per_hour_price',
            default => null,
        };

        $settingValue = $settingKey
            ? Setting::where('key', $settingKey)->where('school_id', $currentSchoolId)->value('value')
            : 0;

        $staff->per_hour_price = $settingValue ? (float) ($settingValue) : 0;
        $staff->is_bologna = $isBolognaStaff;

        return ApiResponseService::success($staff, 'Staff retrieved successfully');
    }

    public function getStaffFeedbackList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            'subject_id' => 'required|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();

        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($user);
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $staff = Staff::query()
            ->excludeSuperAdmin()
            ->select('id', 'full_name')
            ->with([
                'classSubjects' => function ($query) use ($userSchoolId, $filters) {
                    AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null);
                    $query->whereHas('academicContext', function ($q) use ($userSchoolId, $filters) {
                        $q->where('school_id', $userSchoolId)
                            ->where('subject_id', $filters['subject_id']);
                    });
                },
                'classSubjects.academicContext',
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
            ->whereHas('classSubjects', function ($query) use ($userSchoolId, $filters) {
                    AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null);
                $query->whereHas('academicContext', function ($q) use ($userSchoolId, $filters) {
                    $q->where('school_id', $userSchoolId)
                        ->where('subject_id', $filters['subject_id']);
                });
            })
            ->get();

        return ApiResponseService::success($staff, 'Staff retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */

    public function update(Request $request, $id)
    {
        $authUser = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($authUser);

        $staff = Staff::query()
            ->with(['user'])
            ->excludeSuperAdmin()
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

        $oldData = $staff->toArray();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone_number' => ['required', 'string', 'max:20', Rule::unique('users', 'phone_number')->ignore($user->id)],
            'role_id' => ['required', 'exists:roles,id', new RoleTypeRule([RoleTypeEnum::STAFF->value, RoleTypeEnum::TEACHER->value])],
            'password' => 'nullable|string|min:8',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|mimes:jpeg,jpg,png,pdf|max:5120',
            'old_attachments' => 'nullable|array',
            'old_attachments.*' => 'integer|exists:attachments,id',
            // Staff fields
            'full_name' => 'required|string|max:255',
            'gender' => 'required|in:male,female,other',
            'start_date' => 'required|date',
            'birth_date' => 'required|date|before:today',
            'address' => 'required|string|max:500',
            'marital_status' => 'nullable|string',
            'status_id' => 'required|exists:statuses,id',
            //'salary' => 'required|numeric|min:0',
            'type' => ['required', new Enum(StaffTypeEnum::class)],
            'certificate' => 'required|string|max:255|in:diploma,bachelor,master,phd',
            'specialty' => 'nullable|string|max:255',
            'nationality' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:5',
            'school_ids' => 'required|array|min:1',
            'school_ids.*' => 'exists:schools,id',
            'department_ids' => 'required|array|min:1',
            'department_ids.*' => 'exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $departmentIds = $data['department_ids'];
        $schoolIds = $data['school_ids'];

        $userData = Arr::only($data, ['name', 'email', 'phone_number', 'role_id']);
        if (!empty($data['password'])) {
            $userData['password'] = Hash::make($data['password']);
            $userData['plain_password'] = $data['password'];
        }

        if (!empty($userData)) {
            $user->update($userData);
        }

        if ($user->wasChanged('password')) {
            $user->tokens()->delete();
        }

        $attachments = $data['attachments'] ?? [];
        $keptIds = $request->input('old_attachments', []);
        $existingFiles = $staff?->attachments->whereNotIn('id', $keptIds)->pluck('file_path')->toArray();

        $staffData = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'school_ids', 'department_ids', 'attachments']);
        $staff->update($staffData);

        if (empty($attachments) && !empty($existingFiles)) {
            FileUploadHelper::deleteAttachments($existingFiles);
        }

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

        $updatedStaff = $staff->fresh();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedStaff->toArray(),
            action: 'update_staff',
            studentId: null,
            userId: $authUser->id,
            note: 'Staff updated in update method from staff controller'
        );

        return ApiResponseService::success($updatedStaff, 'Staff updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $authUser = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStaffFilters($authUser);

        $staff = Staff::query()
            ->excludeSuperAdmin()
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

        $oldData = $staff->toArray();

        $staff->delete();

        if ($user) {
            $user->delete();
        }

        $this->actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_staff',
            studentId: null,
            userId: $authUser->id,
            note: 'Staff deleted in destroy method from staff controller'
        );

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
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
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
            'semester_ids' => 'required|array|min:1',
            'semester_ids.*' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'staffs' => 'required|array|min:1',
            'staffs.*.staff_id' => 'required|exists:staffs,id',
            'staffs.*.subject_ids' => 'required|array|min:1',
            'staffs.*.subject_ids.*' => 'required|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $filters = [
            'semester_ids' => $data['semester_ids'],
            'department_id' => $data['department_id'],
            'school_class_id' => $data['school_class_id'],
            'section_id' => $data['section_id'],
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
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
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
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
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
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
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
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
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
        } else {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
