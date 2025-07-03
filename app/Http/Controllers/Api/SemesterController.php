<?php

namespace App\Http\Controllers\Api;

use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class SemesterController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $semesters = Semester::query()
            ->with(['status:id,name', 'department:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($semesters, 'Semesters fetched successfully');
    }

    public function getSemesterList()
    {
        $semesters = Semester::query()
            ->select('id', 'name')
            ->orderBy('sort')
            ->get();

        return ApiResponseService::success($semesters, 'Semesters list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:semesters,name',
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
            //'sort' => 'required|integer|unique:semesters,sort',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;
        $data['sort'] = 1;

        $semester = Semester::create($data);

        return ApiResponseService::success($semester, 'Semester created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $semester = Semester::with(['status:id,name', 'department:id,name', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($semester, 'Semester retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $semester = Semester::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('semesters', 'name')->ignore($semester->id)],
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
            //'sort' => ['required', 'integer', Rule::unique('semesters', 'sort')->ignore($semester->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $semester->update($validator->validated());

        return ApiResponseService::success($semester, 'Semester updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $semester = Semester::findOrFail($id);
        $semester->delete();

        return ApiResponseService::success(null, 'Semester deleted successfully');
    }
}
