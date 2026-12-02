<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;
use App\Helpers\UtilityHelper;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Expense;
use App\Models\Student;
use App\Models\Activity;
use App\Models\Homework;
use App\Enums\StatusEnum;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Models\AcademicContext;
use App\Helpers\PermissionHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $user = $request->user();
        [$departmentId, $schoolId] = $this->getDashboardFilters($user);

        // Shared filter closure
        $academicFilter = function ($query) use ($departmentId, $schoolId) {
            $query->whereIn('school_id', $schoolId);
            if ($departmentId) {
                $query->whereIn('department_id', $departmentId);
            }
            AcademicYearScope::context($query);
        };

        $data = [];

        if (PermissionHelper::hasPermission($user, ['view homework'])) {
            $data['homework_count'] = Homework::query()
                ->where('status_id', StatusEnum::APPROVED->value)
                ->whereHas('academicContext', $academicFilter)
                ->when(!empty($filters['start_date']), fn($q) => $q->where('created_at', '>=', $filters['start_date']))
                ->when(!empty($filters['end_date']), fn($q) => $q->where('created_at', '<=', $filters['end_date']))
                ->count();
        }

        if (PermissionHelper::hasPermission($user, ['view activity'])) {
            $data['activity_count'] = Activity::query()
                ->whereHas('academicContext', $academicFilter)
                ->count();
        }


        if (PermissionHelper::hasPermission($user, ['view class'])) {
            $data['school_class_count'] = AcademicContext::query()
                ->where($academicFilter)
                ->distinct('school_class_id')
                ->count('school_class_id');
        }

        if (PermissionHelper::hasPermission($user, ['view subject'])) {
            $data['subject_count'] = AcademicContext::query()
                ->where($academicFilter)
                ->distinct('subject_id')
                ->count('subject_id');
        }

        if (PermissionHelper::hasPermission($user, ['view expense'])) {
            $data['total_expenses'] = Expense::query()
                ->whereHas('academicContext', $academicFilter)
                ->when(!empty($filters['start_date']), fn($q) => $q->where('created_at', '>=', $filters['start_date']))
                ->when(!empty($filters['end_date']), fn($q) => $q->where('created_at', '<=', $filters['end_date']))
                ->sum('amount');
        }

        if (PermissionHelper::hasPermission($user, ['view staff'])) {
            $data['staff_count'] = Staff::query()
                ->excludeSuperAdmin()
                ->whereHas('schools', fn ($query) => $query->whereIn('schools.id', $schoolId))
                ->when($departmentId, function ($query) use ($departmentId, $schoolId) {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                })
                ->when(!empty($filters['start_date']), fn($q) => $q->where('created_at', '>=', $filters['start_date']))
                ->when(!empty($filters['end_date']), fn($q) => $q->where('created_at', '<=', $filters['end_date']))
                ->count();
        }

        if (PermissionHelper::hasPermission($user, ['view student'])) {
            $data['student_count'] = Student::query()
                ->whereIn('school_id', $schoolId)
                ->when($departmentId, function ($query) use ($departmentId, $schoolId) {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                })
                ->when(!empty($filters['start_date']), fn($q) => $q->where('created_at', '>=', $filters['start_date']))
                ->when(!empty($filters['end_date']), fn($q) => $q->where('created_at', '<=', $filters['end_date']))
                ->count();
        }

        return ApiResponseService::success($data, 'Dashboard info fetched successfully');
    }

    private function getDashboardFilters(User $user): array
    {
        // The dashboard always filters by school; no departments means the whole school.
        [$departmentId, $schoolId] = UtilityHelper::staffScope($user, false);

        return [$departmentId, $schoolId];
    }
}
