<?php

namespace App\Http\Controllers\Api;

use App\Models\FeeType;
use Illuminate\Http\Request;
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

        $feeTypes = FeeType::query()
            ->with(['addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($feeTypes, 'Fee types fetched successfully');
    }

    public function getFeeTypeList()
    {
        $feeTypes = FeeType::query()
            ->select('id', 'name')
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($feeTypes, 'Fee type list fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:fee_types,name',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $feeType = FeeType::create($data);

        return ApiResponseService::success($feeType, 'Fee type created successfully');
    }

    public function show(string $id)
    {
        $feeType = FeeType::with(['addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($feeType, 'Fee type retrieved successfully');
    }

    public function update(Request $request, string $id)
    {
        $feeType = FeeType::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('fee_types', 'name')->ignore($feeType->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $feeType->update($validator->validated());

        return ApiResponseService::success($feeType, 'Fee type updated successfully');
    }

    public function destroy(string $id)
    {
        $feeType = FeeType::findOrFail($id);

        $feeType->delete();

        return ApiResponseService::success(null, 'Fee type deleted successfully');
    }
}
