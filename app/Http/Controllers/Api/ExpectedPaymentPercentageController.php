<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Models\ExpectedPaymentPercentage;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ExpectedPaymentPercentageController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $expectedPaymentPercentages = ExpectedPaymentPercentage::query()
            ->with(['addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('date', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($expectedPaymentPercentages, 'Expected payment percentages fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date|unique:expected_payment_percentages,date',
            'percentage' => 'required|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $data['added_by'] = $request->user()->id;

        $expectedPaymentPercentage = ExpectedPaymentPercentage::create($data);

        return ApiResponseService::success($expectedPaymentPercentage, 'Expected payment percentage created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $expectedPaymentPercentage = ExpectedPaymentPercentage::with(['addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($expectedPaymentPercentage, 'Expected payment percentage retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $expectedPaymentPercentage = ExpectedPaymentPercentage::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'date' => ['required', 'date', Rule::unique('expected_payment_percentages', 'date')->ignore($expectedPaymentPercentage->id)],
            'percentage' => 'required|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $expectedPaymentPercentage->update($validator->validated());

        return ApiResponseService::success($expectedPaymentPercentage, 'Expected payment percentage updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $expectedPaymentPercentage = ExpectedPaymentPercentage::findOrFail($id);
        $expectedPaymentPercentage->delete();

        return ApiResponseService::success(null, 'Expected payment percentage deleted successfully');
    }
}
