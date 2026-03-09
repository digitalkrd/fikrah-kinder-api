<?php

namespace App\Http\Controllers\Api;

use App\Models\FeeType;
use App\Rules\UniqueRule;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class FeeTypeController extends Controller
{
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $feeTypes = FeeType::query()
            ->with(['addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->whereNotNull('school_id')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($feeTypes, 'Fee types fetched successfully');
    }

    public function getFeeTypeList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $feeTypes = FeeType::query()
            ->select('id', 'name')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                $query->where(function ($q) use ($isStudent, $schoolId) {
                    if ($isStudent) {
                        $q->where('school_id', $schoolId)
                            ->orWhereNull('school_id');
                    } else {
                        $q->whereIn('school_id', $schoolId)
                            ->orWhereNull('school_id');
                    }
                });
            })
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($feeTypes, 'Fee type list fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('fee_types', 'name', $request->user())],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;
        $data['school_id'] = $schoolId;

        $feeType = FeeType::create($data);

        return ApiResponseService::success($feeType, 'Fee type created successfully');
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $feeType = FeeType::query()
            ->with(['addedBy:id,name'])
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->whereNotNull('school_id')
            ->findOrFail($id);

        return ApiResponseService::success($feeType, 'Fee type retrieved successfully');
    }

    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $feeType = FeeType::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->whereNotNull('school_id')
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('fee_types', 'name', $request->user())->ignore($feeType->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $feeType->update($validator->validated());

        return ApiResponseService::success($feeType, 'Fee type updated successfully');
    }

    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $feeType = FeeType::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->whereNotNull('school_id')
            ->findOrFail($id);

        $feeType->delete();

        return ApiResponseService::success(null, 'Fee type deleted successfully');
    }
}
