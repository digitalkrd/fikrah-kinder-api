<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusEnum;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Jobs\UpdateAcademicYearJob;
use App\Models\AcademicYear;
use App\Models\School;
use App\Rules\UniqueRule;
use App\Services\AcademicYearActivationService;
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
            ->select('id', 'title', 'start_date', 'end_date', 'status_id', 'is_locked', 'rollover_status')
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

        if ($academicYear->rollover_status === 'pending') {
            return ApiResponseService::error(null, 'Activation is pending for this academic year.', 409);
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
            if ($year->rollover_status === 'pending') {
                return ApiResponseService::error(null, 'Activation is pending for this academic year.', 409);
            }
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
        [$isStudent, , $schoolIds] = UtilityHelper::getSchoolAndDepartmentFilter($request->user());
        $allowedSchoolIds = $isStudent ? [$schoolIds] : (array) $schoolIds;

        return DB::transaction(function () use ($request, $allowedSchoolIds) {
            $year = AcademicYear::whereIn('school_id', $allowedSchoolIds)->find($request->academic_year_id);
            if (! $year) {
                return ApiResponseService::error(null, 'Academic year not found for your school', 404);
            }
            // Return promptly while a worker is processing; do not wait on its long transaction.
            if ($year->rollover_status === 'pending') {
                return $this->pendingActivationResponse($year, (int) $request->status_id);
            }
            School::whereKey($year->school_id)->lockForUpdate()->firstOrFail();
            $year = AcademicYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            if ($year->rollover_status === 'pending') {
                return $this->pendingActivationResponse($year, (int) $request->status_id);
            }
            if ($year->is_locked) {
                return ApiResponseService::error(null, 'Unlock the academic year before changing its status.', 409);
            }
            $statusId = (int) $request->status_id;
            if ($statusId === StatusEnum::ACTIVE->value && (int) $year->status_id !== StatusEnum::ACTIVE->value) {
                if (AcademicYear::where('school_id', $year->school_id)->where('rollover_status', 'pending')->exists()) {
                    return ApiResponseService::error(null, 'Another year activation is pending for this school.', 409);
                }
                $automatic = config("academic_year.schools.{$year->school_id}.automatic_rollover", false);
                $previous = $automatic ? AcademicYear::where('school_id', $year->school_id)->where('sort', $year->sort - 1)->first() : null;
                if ($automatic && $year->sort > 1 && ! $previous) {
                    return ApiResponseService::error(null, 'The new academic year must follow the previous year sort.', 409);
                }
                if ($previous) {
                    if ((int) $previous->status_id !== StatusEnum::ACTIVE->value || $previous->is_locked) {
                        return ApiResponseService::error(null, 'The previous academic year must still be active and unlocked before requesting rollover.', 409);
                    }
                    if (! $request->user()->staff?->schools()->where('schools.id', $year->school_id)->exists()) {
                        return ApiResponseService::error(null, 'A staff user assigned to this school must activate the year.', 403);
                    }
                    $queueConnection = config('queue.connections.database.connection') ?: config('database.default');
                    if (config('queue.connections.database.driver') !== 'database' || $queueConnection !== config('database.default')) {
                        return ApiResponseService::error(null, 'Configure the database queue on the application database before activation.', 409);
                    }
                    $year->rollover_status = 'pending';
                    $year->save();
                    UpdateAcademicYearJob::dispatch($request->user(), (int) $year->school_id, (int) $year->id, true, (int) $previous->id)
                        ->onConnection('database')->onQueue('academic-year-rollover')->beforeCommit();

                    return ApiResponseService::success($year, 'Activation requested. The current year stays active until the rollover finishes successfully.');
                }
                app(AcademicYearActivationService::class)->activate($year);
            } else {
                $year->update(['status_id' => $statusId]);
            }

            return ApiResponseService::success($year, 'Academic year status updated successfully');
        });
    }

    private function pendingActivationResponse(AcademicYear $year, int $statusId)
    {
        if ($statusId !== StatusEnum::ACTIVE->value) {
            return ApiResponseService::error(null, 'Activation is pending. Wait for the rollover before changing this year.', 409);
        }

        return ApiResponseService::success($year, 'Activation is pending. The current year is unchanged until rollover succeeds.');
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
        if ($academicYear->rollover_status === 'pending') {
            return ApiResponseService::error(null, 'Activation is pending for this academic year.', 409);
        }
        $academicYear->delete();

        return ApiResponseService::success(null, 'Academic year deleted successfully');
    }
}
