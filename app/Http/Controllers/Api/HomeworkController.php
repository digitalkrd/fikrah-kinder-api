<?php

namespace App\Http\Controllers\Api;

use App\Models\Homework;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class HomeworkController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $homeworks = Homework::query()
            ->with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('title', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($homeworks, 'homeworks fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:homeworks,title',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'subject_id' => 'required|exists:subjects,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'mark' => 'required|numeric',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $homework = Homework::create($data);

        return ApiResponseService::success($homework, 'Homework created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $homework = Homework::with(['schoolClass:id,name', 'section:id,name', 'subject:id,name', 'addedBy:id,name'])
            ->findOrFail($id);

        return ApiResponseService::success($homework, 'Homework retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $homework = Homework::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', Rule::unique('homeworks', 'title')->ignore($homework->id)],
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'subject_id' => 'required|exists:subjects,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'mark' => 'required|numeric',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $homework->update($validator->validated());

        return ApiResponseService::success($homework, 'Homework updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $homework = Homework::findOrFail($id);
        $homework->delete();

        return ApiResponseService::success(null, 'Homework deleted successfully');
    }
}
