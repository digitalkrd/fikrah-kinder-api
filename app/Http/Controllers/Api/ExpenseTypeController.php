<?php

namespace App\Http\Controllers\Api;

use App\Models\ExpenseType;
use Illuminate\Http\Request;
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

        $expenseTypes = ExpenseType::query()
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($expenseTypes, 'Expense types fetched successfully');
    }

    public function getExpenseTypeList()
    {
        $expenseTypes = ExpenseType::query()
            ->select('id', 'name')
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
            'name' => 'required|string|max:255|unique:expense_types,name',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $expenseType = ExpenseType::create($data);

        return ApiResponseService::success($expenseType, 'Expense type created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $expenseType = ExpenseType::findOrFail($id);

        return ApiResponseService::success($expenseType, 'Expense type retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $expenseType = ExpenseType::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('expense_types', 'name')->ignore($expenseType->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $expenseType->update($validator->validated());

        return ApiResponseService::success($expenseType, 'Expense type updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $expenseType = ExpenseType::findOrFail($id);
        $expenseType->delete();

        return ApiResponseService::success(null, 'Expense type deleted successfully');
    }
}