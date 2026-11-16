<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusEnum;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\Setting;
use App\Models\Staff;
use App\Rules\UniqueRule;
use App\Services\ApiResponseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                fn ($q) => $q->where(function ($query) use ($search) {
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
            // ->with(['status:id,name'])
            ->select('id', 'title', 'start_date', 'end_date', 'status_id', 'is_locked')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            // ->where('status_id', StatusEnum::ACTIVE->value)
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

    public function updateLock(Request $request, string $id)
    {
        if (! in_array($request->user()?->role?->name, ['admin', 'super_admin'], true)) {
            return ApiResponseService::error(null, 'Only a school administrator can lock or unlock an academic year.', 403);
        }

        $data = $request->validate(['is_locked' => 'required|boolean']);
        [, , $schoolIds] = UtilityHelper::getSchoolAndDepartmentFilter($request->user());

        return DB::transaction(function () use ($request, $id, $data, $schoolIds) {
            $year = AcademicYear::whereIn('school_id', (array) $schoolIds)
                ->lockForUpdate()->findOrFail($id);
            if ($data['is_locked'] && $year->status_id == StatusEnum::ACTIVE->value) {
                return ApiResponseService::error(null, 'Deactivate the academic year before locking it.', 409);
            }
            $oldLock = (bool) $year->is_locked;
            $year->is_locked = (bool) $data['is_locked'];
            $year->save();
            if ($oldLock !== $year->is_locked) {
                \App\Models\ActionLog::create([
                    'user_id' => $request->user()->id,
                    'added_by' => $request->user()->id,
                    'action' => $year->is_locked ? 'academic_year_locked' : 'academic_year_unlocked',
                    'old_data' => ['academic_year_id' => $year->id, 'is_locked' => $oldLock],
                    'new_data' => ['academic_year_id' => $year->id, 'is_locked' => $year->is_locked],
                ]);
            }

            return ApiResponseService::success($year, 'Academic year lock updated successfully');
        });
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
        $allowedSchoolIds = $isStudent ? [$schoolId] : (array) $schoolId;

        return DB::transaction(function () use ($request, $allowedSchoolIds) {
            // Resolve the authorized year before changing any records.
            $academicYear = AcademicYear::query()
                ->whereIn('school_id', $allowedSchoolIds)
                ->whereKey($request->academic_year_id)
                ->lockForUpdate()->first();

            if (! $academicYear) {
                return ApiResponseService::error(null, 'Academic year not found for your school', 404);
            }

            if ($academicYear->is_locked) {
                return ApiResponseService::error(null, 'Unlock the academic year before changing its status.', 409);
            }

            $statusId = (int) $request->status_id;
            $schoolId = $academicYear->school_id;
            if ($statusId === StatusEnum::ACTIVE->value
                && $academicYear->status_id != StatusEnum::ACTIVE->value) {
                AcademicYear::where('school_id', $schoolId)
                    ->where('id', '!=', $academicYear->id)
                    ->where('status_id', '!=', StatusEnum::INACTIVE->value)
                    ->update(['status_id' => StatusEnum::INACTIVE->value]);

                Department::where('school_id', $schoolId)
                    ->update(['academic_year_id' => $academicYear->id]);

                $leaveBalance = Setting::where('key', 'leave_request_balance')
                    ->where('school_id', $schoolId)->value('value') ?? 0;

                Staff::query()->excludeSuperAdmin()
                    ->whereHas('schools', fn ($query) => $query->where('schools.id', $schoolId))
                    ->update([
                        'leave_request_balance' => $leaveBalance,
                        'remaining_leave_request_balance' => DB::raw('remaining_leave_request_balance + '.(float) $leaveBalance),
                    ]);

                // Rollover is dispatched separately after activation is verified.
            }

            $academicYear->update(['status_id' => $statusId]);

            return ApiResponseService::success($academicYear, 'Academic year status updated successfully');
        });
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
