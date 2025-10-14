<?php

namespace App\Http\Controllers\Api;

use App\Models\Staff;
use App\Models\Setting;
use App\Enums\StatusEnum;
use App\Rules\UniqueRule;
use App\Models\Department;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Jobs\updateAcademicYearJob;
use App\Http\Controllers\Controller;
use App\Jobs\updateAcademicYearData;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class AcademicYearController extends Controller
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

        $academicYears = AcademicYear::query()
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('title', 'like', "%$search%");
                })
            )
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($academicYears, 'Academic years fetched successfully');
    }

    public function getAcademicYearList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $academicYears = AcademicYear::query()
            //->with(['status:id,name'])
            ->select('id', 'title', 'start_date', 'end_date', 'status_id')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            //->where('status_id', StatusEnum::ACTIVE->value)
            ->orderBy('sort')
            ->get()
            ->map(function ($academicYear) {
                $academicYear->is_active = $academicYear->status_id == StatusEnum::ACTIVE->value;
                return $academicYear;
            });

        return ApiResponseService::success($academicYears, 'Academic year list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('academic_years', 'title', $request->user())],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'sort' => ['required', 'integer', UniqueRule::for('academic_years', 'sort', $request->user())],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['school_id'] = $schoolId;
        $data['status_id'] = StatusEnum::INACTIVE->value;

        $academicYear = AcademicYear::create($data);

        return ApiResponseService::success($academicYear, 'Academic year created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $academicYear = AcademicYear::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($academicYear, 'Academic year retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $academicYear = AcademicYear::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('academic_years', 'title', $request->user())->ignore($academicYear->id)],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'sort' => ['required', 'integer', UniqueRule::for('academic_years', 'sort', $request->user())->ignore($academicYear->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $academicYear->update($validator->validated());

        return ApiResponseService::success($academicYear, 'Academic year updated successfully');
    }

    public function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'academic_year_id' => 'required|exists:academic_years,id',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        [$currentDepartmentId, $currentSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $statusId = $request->status_id;
        $academicYearId = $request->academic_year_id;

        if ($statusId == StatusEnum::ACTIVE->value) {
            AcademicYear::query()
                ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                    if ($isStudent) {
                        $query->where('school_id', $schoolId);
                    } else {
                        $query->whereIn('school_id', $schoolId);
                    }
                })
                ->where('id', '!=', $academicYearId)
                ->update(['status_id' => StatusEnum::INACTIVE->value]);

            Department::query()
                ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                    if ($isStudent) {
                        $query->where('school_id', $schoolId);
                    } else {
                        $query->whereIn('school_id', $schoolId);
                    }
                })
                ->update(['academic_year_id' => $academicYearId]);

            $leaveBalance = Setting::where('key', 'leave_request_balance')
                ->where('school_id', $currentSchoolId)
                ->value('value') ?? 0;

            Staff::query()
                ->excludeSuperAdmin()
                ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                    if ($isStudent) {
                        $query->whereHas('schools', fn($q) => $q->where('schools.id', $schoolId));
                    } else {
                        $query->whereHas('schools', fn($q) => $q->whereIn('schools.id', $schoolId));
                    }
                })
                ->update([
                    'leave_request_balance' => $leaveBalance,
                    'remaining_leave_request_balance' => DB::raw("remaining_leave_request_balance + {$leaveBalance}"),
                ]);

            //updateAcademicYearJob::dispatch($user);
        }

        $academicYear = AcademicYear::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->find($academicYearId);
        $academicYear->update(['status_id' => $statusId]);

        return ApiResponseService::success($academicYear, 'Academic year status updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $academicYear = AcademicYear::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);
        $academicYear->delete();

        return ApiResponseService::success(null, 'Academic year deleted successfully');
    }
}
