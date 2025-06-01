<?php

namespace App\Http\Controllers\Api;

use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class SchoolController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $schools = School::query()
            ->with(['schoolType:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($schools, 'Schools fetched successfully');
    }

    public function getSchoolList()
    {
        $schools = School::query()
            ->select('id', 'name')
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($schools, 'Schools list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:schools,name',
            'school_type_id' => 'required|exists:school_types,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $school = School::create($data);

        return ApiResponseService::success($school, 'School created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $school = School::with(['schoolType:id,name'])->findOrFail($id);

        return ApiResponseService::success($school, 'School retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $school = School::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('schools', 'name')->ignore($school->id)],
            'school_type_id' => 'required|exists:school_types,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $school->update($validator->validated());

        return ApiResponseService::success($school, 'School updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $school = School::findOrFail($id);
        $school->delete();

        return ApiResponseService::success(null, 'School deleted successfully');
    }
}
