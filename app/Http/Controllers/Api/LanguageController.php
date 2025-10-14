<?php

namespace App\Http\Controllers\Api;

use App\Models\Language;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class LanguageController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $languages = Language::query()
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

        return ApiResponseService::success($languages, 'Languages fetched successfully');
    }

    public function getLanguageList()
    {
        $languages = Language::query()
            ->select('id', 'name')
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($languages, 'Language list fetched successfully');
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:languages,name',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $language = Language::create($data);

        return ApiResponseService::success($language, 'Language created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $language = Language::findOrFail($id);

        return ApiResponseService::success($language, 'Language retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $language = Language::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('languages', 'name')->ignore($language->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $language->update($validator->validated());

        return ApiResponseService::success($language, 'Language updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $language = Language::findOrFail($id);
        $language->delete();

        return ApiResponseService::success(null, 'Language deleted successfully');
    }
}
