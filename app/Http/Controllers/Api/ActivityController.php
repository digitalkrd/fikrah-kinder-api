<?php

namespace App\Http\Controllers\Api;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ActivityController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $activities = Activity::query()
            ->with(['semester:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
                    ->orWhere('mark', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($activities, 'Activities fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:activities,name',
            'sort' => 'required|integer|unique:activities,sort',
            'mark' => 'required|numeric',
            'semester_id' => 'required|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $activity = Activity::create($data);

        return ApiResponseService::success($activity, 'Activity created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $activity = Activity::with(['semester:id,name', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($activity, 'Activity retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $activity = Activity::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('activities', 'name')->ignore($activity->id)],
            'sort' => ['required', 'integer', Rule::unique('activities', 'sort')->ignore($activity->id)],
            'mark' => 'required|numeric',
            'semester_id' => 'required|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $activity->update($validator->validated());

        return ApiResponseService::success($activity, 'Activity updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $activity = Activity::findOrFail($id);
        $activity->delete();

        return ApiResponseService::success(null, 'Activity deleted successfully');
    }
}
