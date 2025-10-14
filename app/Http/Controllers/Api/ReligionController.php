<?php

namespace App\Http\Controllers\Api;

use App\Models\Religion;
use App\Rules\UniqueRule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ReligionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $religions = Religion::query()
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('name', 'like', "%$search%");
                })
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($religions, 'Religions fetched successfully');
    }

    public function getReligionList()
    {
        $religions = Religion::query()
            ->select('id', 'name')
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($religions, 'Religion list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('religions', 'name', $request->user())],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $religion = Religion::create($data);

        return ApiResponseService::success($religion, 'Religion created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $religion = Religion::findOrFail($id);

        return ApiResponseService::success($religion, 'Religion retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $religion = Religion::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', UniqueRule::for('religions', 'name', $request->user())->ignore($religion->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $religion->update($validator->validated());

        return ApiResponseService::success($religion, 'Religion updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $religion = Religion::findOrFail($id);
        $religion->delete();

        return ApiResponseService::success(null, 'Religion deleted successfully');
    }
}
