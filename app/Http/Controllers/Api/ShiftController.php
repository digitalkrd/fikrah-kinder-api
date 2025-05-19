<?php

namespace App\Http\Controllers\Api;

use App\Models\Shift;
use Illuminate\Http\Request;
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

        $shifts = Shift::query()
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($shifts, 'Shifts fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:shifts,name',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $shift = Shift::create($data);

        return ApiResponseService::success($shift, 'Shift created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $shift = Shift::findOrFail($id);

        return ApiResponseService::success($shift, 'Shift retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $shift = Shift::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('shifts', 'name')->ignore($shift->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $shift->update($validator->validated());

        return ApiResponseService::success($shift, 'Shift updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $shift = Shift::findOrFail($id);
        $shift->delete();

        return ApiResponseService::success(null, 'Shift deleted successfully');
    }
}
