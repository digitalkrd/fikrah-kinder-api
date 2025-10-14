<?php

namespace App\Http\Controllers\Api;

use App\Models\Setting;
use App\Rules\UniqueRule;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class SettingController extends Controller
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

        $settings = Setting::query()
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('key', 'like', "%$search%")
                        ->orWhere('value', 'like', "%$search%");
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

        return ApiResponseService::success($settings, 'Settings fetched successfully');
    }

    public function getSettingList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $settings = Setting::query()
            ->select('id', 'key', 'value')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($settings, 'Settings list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'key' => ['required', 'string', 'max:255', UniqueRule::for('settings', 'key', $request->user())],
            'value' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['school_id'] = $schoolId;

        $setting = Setting::create($data);

        return ApiResponseService::success($setting, 'Setting created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $setting = Setting::query()
            ->when($schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($setting, 'Setting retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $setting = Setting::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            //'key' => ['required', 'string', 'max:255', Rule::unique('settings', 'key')->ignore($setting->id)],
            'value' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        if ($setting->key == 'is_student_feedback_enabled' && !in_array((int) $data['value'], [0, 1])) {
            return ApiResponseService::error([], 'Student Feedback enabled should be equal to 0 or 1.', 400);
        }

        $setting->update($data);

        return ApiResponseService::success($setting, 'Setting updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $setting = Setting::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);
        $setting->delete();

        return ApiResponseService::success(null, 'Setting deleted successfully');
    }
}
