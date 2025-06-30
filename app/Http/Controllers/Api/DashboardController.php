<?php

namespace App\Http\Controllers\Api;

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
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $filters = $validator->validated();
        $user = $request->user();
        [$academicYearId, $departmentId, $schoolId] = $this->getDashboardFilters($user);

        // Shared filter closure
        $academicFilter = function ($query) use ($departmentId, $schoolId, $academicYearId) {
            if ($departmentId) {
                $query->whereIn('department_id', $departmentId);
            }

            if ($schoolId) {
                $query->whereIn('school_id', $schoolId);
            }

            if ($academicYearId) {
                $query->whereIn('academic_year_id', $academicYearId);
            }
        };

        // Homework count
        $homeworkCount = Homework::query()
            ->where('status_id', StatusEnum::APPROVED->value)
            ->when($departmentId && $schoolId, function ($query) use ($academicFilter) {
                $query->whereHas('academicContext', $academicFilter);
            })
            ->when(!empty($filters['start_date']), fn($q, $startDate) => $q->where('created_at', '>=', Carbon::parse($startDate)->toDateTimeString()))
            ->when(!empty($filters['end_date']), fn($q, $endDate) => $q->where('created_at', '<=', Carbon::parse($endDate)->toDateTimeString()))
            ->count();

        // Activity count
        $activityCount = Activity::query()
            ->when($departmentId && $schoolId, function ($query) use ($academicFilter) {
                $query->whereHas('academicContext', $academicFilter);
            })
            ->count();

        // School class count
        $schoolClassCount = AcademicContext::query()
            ->where($academicFilter)
            ->distinct('school_class_id')
            ->count('school_class_id');

        // Subject count
        $subjectCount = AcademicContext::query()
            ->where($academicFilter)
            ->distinct('subject_id')
            ->count('subject_id');

        // Total expense
        $totalExpenses = Expense::query()
            ->when($departmentId && $schoolId, function ($query) use ($academicFilter) {
                $query->whereHas('academicContext', $academicFilter);
            })
            ->when(!empty($filters['start_date']), fn($q, $startDate) => $q->where('created_at', '>=', Carbon::parse($startDate)->toDateTimeString()))
            ->when(!empty($filters['end_date']), fn($q, $endDate) => $q->where('created_at', '<=', Carbon::parse($endDate)->toDateTimeString()))
            ->sum('amount');

        // Total staff
        $staffCount = Staff::query()
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereHas('departments', function ($q) use ($departmentId) {
                    $q->whereIn('department_id', $departmentId);
                });
                $query->whereHas('schools', function ($q) use ($schoolId) {
                    $q->whereIn('school_id', $schoolId);
                });
            })
            ->when(!empty($filters['start_date']), fn($q, $startDate) => $q->where('created_at', '>=', Carbon::parse($startDate)->toDateTimeString()))
            ->when(!empty($filters['end_date']), fn($q, $endDate) => $q->where('created_at', '<=', Carbon::parse($endDate)->toDateTimeString()))
            ->count();

        // Total student
        $studentCount = Student::query()
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereIn('department_id', $departmentId)
                    ->whereIn('school_id', $schoolId);
            })
            ->when(!empty($filters['start_date']), fn($q, $startDate) => $q->where('created_at', '>=', Carbon::parse($startDate)->toDateTimeString()))
            ->when(!empty($filters['end_date']), fn($q, $endDate) => $q->where('created_at', '<=', Carbon::parse($endDate)->toDateTimeString()))
            ->count();

        return ApiResponseService::success([
            'homework_count'     => $homeworkCount,
            'activity_count'     => $activityCount,
            'school_class_count' => $schoolClassCount,
            'subject_count'      => $subjectCount,
            'total_expenses'     => $totalExpenses,
            'staff_count'        => $staffCount,
            'student_count'      => $studentCount,
        ], 'Dashboard info fetched successfully');
    }

    private function getDashboardFilters(User $user): array
    {
        if ($user->role_id !== RoleEnum::ADMIN->value) {
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();

            $academicYearId = Department::whereIn('id', $departmentId)
                ->pluck('academic_year_id')
                ->filter()
                ->unique()
                ->values()
                ->toArray();
        } else {
            $departmentId = false;
            $schoolId = false;
            $academicYearId = false;
        }

        return [$academicYearId, $departmentId, $schoolId];
    }
}
