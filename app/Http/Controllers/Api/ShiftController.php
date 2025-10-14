<?php

namespace App\Http\Controllers\Api;

use App\Models\Shift;
use App\Rules\UniqueRule;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ShiftController extends Controller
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

        $shifts = Shift::query()
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('name', 'like', "%$search%");
                })
            )
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($shifts, 'Shifts fetched successfully');
    }

    public function getShiftList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $shifts = Shift::query()
            ->select('id', 'name')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($shifts, 'Shift list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('shifts', 'name', $request->user())],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['school_id'] = $schoolId;

        $shift = Shift::create($data);

        return ApiResponseService::success($shift, 'Shift created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $shift = Shift::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($shift, 'Shift retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $shift = Shift::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('shifts', 'name', $request->user())->ignore($shift->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $shift->update($validator->validated());

        return ApiResponseService::success($shift, 'Shift updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $shift = Shift::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);
        $shift->delete();

        return ApiResponseService::success(null, 'Shift deleted successfully');
    }
}
