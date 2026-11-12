<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Homework;
use App\Enums\StatusEnum;
use App\Models\Department;
use Illuminate\Support\Arr;
use App\Enums\StaffTypeEnum;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Services\ActionLogService;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Validation\Rules\Enum;
use App\Enums\LeaveRequestCategoryEnum;
use Illuminate\Support\Facades\Validator;

class LeaveRequestController extends Controller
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
            'category' => ['nullable', new Enum(LeaveRequestCategoryEnum::class)],
            'type' => 'nullable|string:in:day,hour',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $leaveRequests = LeaveRequest::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->with([
                'academicContext.semester:id,name',
                'academicContext.department:id,name',
                'academicContext.school:id,name',
                'status:id,name',
                'staff:id,full_name',
                'addedBy:id,name'
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(title) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->when(!$isStaffAdmin, fn($q) => $q->where('staff_id', $staff->id))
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

        return ApiResponseService::success($leaveRequests, 'Leave requests fetched successfully');
    }

    public function getCategories()
    {
        $leaveRequestCategories = LeaveRequestCategoryEnum::values();

        return ApiResponseService::success($leaveRequestCategories, 'Leave request categories fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);
        $isStudent = UtilityHelper::isStudent($user);

        $staffId = null;
        if (!$isStudent) {
            $staffId =  $user?->staff?->id;
        }

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', new Enum(LeaveRequestCategoryEnum::class)],
            'type' => 'required|string:in:day,hour',
            'start_date' => 'required|date',
            'end_date' => 'required_if:type,day|nullable|date|after_or_equal:start_date',
            'total_hour' => 'required_if:type,hour|nullable|numeric',
            'note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($departmentId);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $departmentId)
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        $data['staff_id'] = $staffId;
        $data['added_by'] = $user->id;
        $data['academic_context_id'] = $academicContext->id;
        //$isTeacher = UtilityHelper::isTeacher($user);
        //$data['status_id'] = $isTeacher ? StatusEnum::PENDING->value : StatusEnum::APPROVED;
        $data['status_id'] = StatusEnum::PENDING->value;

        $leaveRequest = LeaveRequest::create($data);

        return ApiResponseService::success($leaveRequest, 'Leave request created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);;
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }
        $leaveRequest = LeaveRequest::query()
            ->with([
                'academicContext.semester:id,name',
                'academicContext.department:id,name',
                'academicContext.school:id,name',
                'status:id,name',
                'staff:id,full_name',
                'addedBy:id,name'
            ])
            ->when(!$isStaffAdmin, fn($q) => $q->where('staff_id', $staff->id))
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

        return ApiResponseService::success($leaveRequest, 'Leave request retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);;
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }
        $leaveRequest = LeaveRequest::query()
            ->when(!$isStaffAdmin, fn($q) => $q->where('staff_id', $staff->id))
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

        if (in_array($leaveRequest->status_id, [StatusEnum::APPROVED->value, StatusEnum::REJECTED->value])) {
            return ApiResponseService::validation([
                'status_id' => ['Cannot update. Leave request already approved or rejected.']
            ], __('trans.validation_failed'));
        }

        $oldData = $leaveRequest->toArray();

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', ''],
            'category' => ['required', new Enum(LeaveRequestCategoryEnum::class)],
            'type' => 'required|string:in:day,hour',
            'start_date' => 'required|date',
            'end_date' => 'required_if:type,day|nullable|date|after_or_equal:start_date',
            'total_hour' => 'required_if:type,hour|nullable|numeric',
            'note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $leaveRequest->update($data);

        $updatedLeaveRequest = $leaveRequest->fresh();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedLeaveRequest->toArray(),
            action: 'update_leave_request',
            studentId: null,
            userId: $user->id,
            note: 'Leave Request updated in update method from leave request controller'
        );

        return ApiResponseService::success($updatedLeaveRequest, 'Leave request updated successfully');
    }

    public function updateStatus(Request $request)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);;
        $isStaffAdmin = false;
        $staff = null;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $validator = Validator::make($request->all(), [
            'leave_request_id' => 'required|exists:leave_requests,id',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $leaveRequest = LeaveRequest::query()
            ->when(!$isStaffAdmin, fn($q) => $q->where('staff_id', $staff->id))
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
            ->findOrFail($request->leave_request_id);

        $oldData = $leaveRequest->toArray();

        $oldStatusId = $leaveRequest->status_id;
        $newStatusId = $request->status_id;

        // If status hasn't changed, just return
        if ($oldStatusId == $newStatusId) {
            return ApiResponseService::success($leaveRequest, 'No changes made.');
        }

        if (!in_array($newStatusId, [StatusEnum::APPROVED->value, StatusEnum::REJECTED->value, StatusEnum::PENDING->value])) {
            return ApiResponseService::validation([
                'status_id' => ['Invalid status. Only approved, rejected, or pending are allowed.']
            ], __('trans.validation_failed'));
        }

        $staff = Staff::findOrFail($leaveRequest->staff_id);

        if ($newStatusId == StatusEnum::APPROVED->value && in_array($oldStatusId, [StatusEnum::REJECTED->value, StatusEnum::PENDING->value])) {
            $this->applyLeaveBalance($staff, $leaveRequest);
        }

        if ($newStatusId == StatusEnum::REJECTED->value && $oldStatusId == StatusEnum::APPROVED->value) {
            $this->rollbackLeaveBalance($staff, $leaveRequest);
        }

        if ($newStatusId == StatusEnum::PENDING->value && $oldStatusId == StatusEnum::APPROVED->value) {
            $this->rollbackLeaveBalance($staff, $leaveRequest);
        }

        $leaveRequest->update(['status_id' => $request->status_id]);

        $updatedLeaveRequest = $leaveRequest->fresh();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedLeaveRequest->toArray(),
            action: 'update_leave_request_status',
            studentId: null,
            userId: $user->id,
            note: 'Leave Request status updated in update status method from leave request controller'
        );

        return ApiResponseService::success($updatedLeaveRequest, 'Leave request status updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $leaveRequest = LeaveRequest::query()
            ->when(!$isStaffAdmin, fn($q) => $q->where('staff_id', $staff->id))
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

        $oldData = $leaveRequest->toArray();

        if ($leaveRequest->status_id == StatusEnum::APPROVED->value) {
            $this->rollbackLeaveBalance($staff, $leaveRequest);
        }

        // if (in_array($leaveRequest->status_id, [StatusEnum::APPROVED->value, StatusEnum::REJECTED->value])) {
        //     return ApiResponseService::validation([
        //         'status_id' => ['Cannot delete. Leave request already approved or rejected.']
        //     ], __('trans.validation_failed'));
        // }

        $leaveRequest->delete();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_leave_request',
            studentId: null,
            userId: $user->id,
            note: 'Leave Request deleted in destroy method from leave request controller'
        );

        return ApiResponseService::success(null, 'Leave request deleted successfully');
    }



    private function applyLeaveBalance(Staff $staff, LeaveRequest $leaveRequest)
    {
        if ($leaveRequest->type === 'day') {
            $days = $this->calculateBusinessDays($leaveRequest->start_date, $leaveRequest->end_date);
            $staff->remaining_leave_request_balance -= $days;
        } elseif ($leaveRequest->type === 'hour') {
            $dailyHours = 8;
            $usedHours = ($staff->remaining_leave_request_hours ?? 0) + $leaveRequest->total_hour;
            // Calculate how many full days
            //$daysToDeduct = intdiv($usedHours, $dailyHours);  // full days
            //$remainingHours = $usedHours % $dailyHours;       // carry over

            // 1. Use floor() instead of intdiv to handle decimals safely
            $daysToDeduct = floor($usedHours / $dailyHours);
            $remainingHours = $usedHours - ($daysToDeduct * $dailyHours);

            if ($daysToDeduct > 0) {
                $staff->remaining_leave_request_balance -= $daysToDeduct;
            }
            // Save leftover hours for next time
            $staff->remaining_leave_request_hours = $remainingHours;
        }

        $staff->save();
    }

    private function rollbackLeaveBalance(Staff $staff, LeaveRequest $leaveRequest)
    {
        if ($leaveRequest->type === 'day') {
            $days = $this->calculateBusinessDays($leaveRequest->start_date, $leaveRequest->end_date);
            $staff->remaining_leave_request_balance += $days;
        } elseif ($leaveRequest->type === 'hour') {
            $dailyHours = 8;
            $totalDebtToRefund = ($staff->remaining_leave_request_hours ?? 0) - $leaveRequest->total_hour;

            if ($totalDebtToRefund < 0) {
                $absDebt = abs($totalDebtToRefund);
                // ceil() finds how many full days we need to 'break' to cover the debt
                // e.g., 10.5 / 8 = 1.31 -> ceil is 2 days.
                $daysToRefund = ceil($absDebt / $dailyHours);
                $staff->remaining_leave_request_balance += $daysToRefund;
                // The new bucket is the difference between the days refunded and the debt
                // e.g., (2 days * 8) - 10.5 = 5.5 hours remaining in the bucket
                $staff->remaining_leave_request_hours = ($daysToRefund * $dailyHours) - $absDebt;
            } else {
                // No days were ever triggered, just reduce the decimal debt
                $staff->remaining_leave_request_hours = $totalDebtToRefund;
            }
        }

        $staff->save();
    }

    private function calculateBusinessDays($start, $end)
    {
        $start = Carbon::parse($start);
        $end = Carbon::parse($end);
        $days = 0;
        while ($start->lte($end)) {
            // Skip Friday (5) and Saturday (6)
            if (!in_array($start->dayOfWeek, [5, 6])) {
                $days++;
            }
            $start->addDay();
        }
        return $days;
    }
}
