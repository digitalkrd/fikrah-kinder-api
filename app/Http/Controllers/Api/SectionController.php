<?php

namespace App\Http\Controllers\Api;

use App\Models\Section;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class SectionController extends Controller
{
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $sections = Section::query()
            ->with(['status:id,name', 'language:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($sections, 'Sections fetched successfully');
    }

    public function getSectionList(Request $request)
    {
        $user = $request->user();
        $isTeacher = UtilityHelper::isTeacher($user);
        $classSubjects = [];
        $sectionIds = [];
        if ($isTeacher) {
            $classSubjects = $user->staff?->classSubjects;
            $sectionIds = $classSubjects?->pluck('academicContext.section_id')->filter()->unique()->toArray() ?? [];
        }

        $sections = Section::query()
            ->select('id', 'name')
            ->when($isTeacher, fn($q) => $q->whereIn('id', $sectionIds))
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($sections, 'Section list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:sections,name',
            'sort' => 'required|integer|unique:sections,sort',
            'status_id' => 'required|exists:statuses,id',
            'language_id' => 'required|exists:languages,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $section = Section::create($data);

        return ApiResponseService::success($section, 'Section created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $section = Section::with(['status:id,name', 'language:id,name', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($section, 'Section retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $section = Section::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('sections', 'name')->ignore($section->id)],
            'sort' => ['required', 'integer', Rule::unique('sections', 'sort')->ignore($section->id)],
            'status_id' => 'required|exists:statuses,id',
            'language_id' => 'required|exists:languages,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $section->update($validator->validated());

        return ApiResponseService::success($section, 'Section updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $section = Section::findOrFail($id);
        $section->delete();

        return ApiResponseService::success(null, 'Section deleted successfully');
    }
}
