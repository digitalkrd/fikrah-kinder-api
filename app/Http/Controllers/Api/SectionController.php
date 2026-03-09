<?php

namespace App\Http\Controllers\Api;

use App\Models\Section;
use App\Models\Student;
use App\Rules\UniqueRule;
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
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $sections = Section::query()
            ->with(['status:id,name', 'language:id,name', 'addedBy:id,name', 'department:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($sections, 'Sections fetched successfully');
    }

    public function getSectionList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        $isTeacher = UtilityHelper::isTeacher($user);
        $classSubjects = [];
        $sectionIds = [];
        if ($isTeacher) {
            $classSubjects = $user->staff?->classSubjects;
            $sectionIds = $classSubjects?->pluck('academicContext.section_id')->filter()->unique()->toArray() ?? [];
        }
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $filters = $validator->validated();

        $sections = Section::query()
            ->select('id', 'name')
            ->when($isTeacher, fn($q) => $q->whereIn('id', $sectionIds))
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->when(isset($filters['department_id']), fn($q) => $q->where('department_id', $filters['department_id']))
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
            //'name' => ['required', 'string', 'max:255', UniqueRule::for('sections', 'name', $request->user())],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sections')->where(function ($query) use ($request) {
                    return $query->where('department_id', $request->department_id)
                        ->whereNull('deleted_at');
                }),
            ],
            'sort' => 'required|integer',
            'status_id' => 'required|exists:statuses,id',
            'language_id' => 'required|exists:languages,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;
        // $data['department_id'] = $departmentId;
        $data['school_id'] = $schoolId;

        $section = Section::create($data);

        return ApiResponseService::success($section, 'Section created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $section = Section::query()
            ->with(['status:id,name', 'language:id,name', 'addedBy:id,name', 'department:id,name'])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        return ApiResponseService::success($section, 'Section retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $section = Section::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sections')
                    ->where(function ($query) use ($request) {
                        return $query->where('department_id', $request->department_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($section->id),
            ],
            'sort' => ['required', 'integer'],
            'status_id' => 'required|exists:statuses,id',
            'language_id' => 'required|exists:languages,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $section->update($validator->validated());

        return ApiResponseService::success($section, 'Section updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $section = Section::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        // Check if any student is assigned to this section
        $studentsCount = Student::where('current_section_id', $section->id)->count();

        if ($studentsCount > 0) {
            return ApiResponseService::error(
                [],
                'Cannot delete section: it is assigned to students.',
                400
            );
        }
        $section->delete();

        return ApiResponseService::success(null, 'Section deleted successfully');
    }
}
