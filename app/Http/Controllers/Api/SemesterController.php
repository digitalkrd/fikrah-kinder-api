<?php

namespace App\Http\Controllers\Api;

use App\Models\Semester;
use App\Rules\UniqueRule;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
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
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $semesters = Semester::query()
            ->with(['status:id,name', 'department:id,name', 'addedBy:id,name'])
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

        return ApiResponseService::success($semesters, 'Semesters fetched successfully');
    }

    public function getSemesterList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $filters = $validator->validated();

        $semesters = Semester::query()
            ->select('id', 'name', 'is_second_trial')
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
            //'name' => ['required', 'string', 'max:255', UniqueRule::for('semesters', 'name', $request->user())],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('semesters')->where(function ($query) use ($request) {
                    return $query->where('department_id', $request->department_id)
                        ->whereNull('deleted_at');
                }),
            ],
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
            'is_second_trial' => 'required|boolean',
            'sort' => ['required', 'integer', UniqueRule::for('semesters', 'sort', $request->user())],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;
        $data['school_id'] = $schoolId;

        $semester = Semester::create($data);

        return ApiResponseService::success($semester, 'Semester created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $semester = Semester::query()
            ->with(['status:id,name', 'department:id,name', 'addedBy:id,name'])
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

        return ApiResponseService::success($semester, 'Semester retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $semester = Semester::query()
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
                Rule::unique('semesters')
                    ->where(function ($query) use ($request) {
                        return $query->where('department_id', $request->department_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($semester->id),
            ],
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
            'is_second_trial' => 'required|boolean',
            'sort' => ['required', 'integer', UniqueRule::for('semesters', 'sort', $request->user())->ignore($semester->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $semester->update($validator->validated());

        return ApiResponseService::success($semester, 'Semester updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $semester = Semester::query()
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
        $semester->delete();

        return ApiResponseService::success(null, 'Semester deleted successfully');
    }
}
