<?php

namespace App\Http\Controllers\Api;

use App\Rules\UniqueRule;
use App\Models\ExpenseType;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ExpenseTypeController extends Controller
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

        $expenseTypes = ExpenseType::query()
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
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($expenseTypes, 'Expense types fetched successfully');
    }

    public function getExpenseTypeList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $expenseTypes = ExpenseType::query()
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

        return ApiResponseService::success($expenseTypes, 'Expense type list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('expense_types', 'name', $request->user())],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['school_id'] = $schoolId;

        $expenseType = ExpenseType::create($data);

        return ApiResponseService::success($expenseType, 'Expense type created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $expenseType = ExpenseType::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($expenseType, 'Expense type retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $expenseType = ExpenseType::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('expense_types', 'name', $request->user())->ignore($expenseType->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $expenseType->update($validator->validated());

        return ApiResponseService::success($expenseType, 'Expense type updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $expenseType = ExpenseType::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);
        $expenseType->delete();

        return ApiResponseService::success(null, 'Expense type deleted successfully');
    }
}
