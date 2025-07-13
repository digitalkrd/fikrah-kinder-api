<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleEnum;
use App\Enums\StatusEnum;
use App\Models\Department;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class DepartmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $departments = Department::query()
            ->with(['school:id,name', 'academicYear:id,title', 'addedBy:id,name'])
            ->withCount('departmentSchoolClassPrices')
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($departments, 'Departments fetched successfully');
    }

    public function getDepartmentList(Request $request)
    {
        $user = $request->user();
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
        } else if ($user->role_id !== RoleEnum::ADMIN->value) {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
        } else {
            $isStudent = false;
            $departmentId = false;
        }

        $departments = Department::query()
            ->select('id', 'name')
            ->withCount('departmentSchoolClassPrices')
            ->when($departmentId, function ($query) use ($isStudent, $departmentId) {
                if ($isStudent) {
                    $query->where('id', $departmentId);
                } else {
                    $query->whereIn('id', $departmentId);
                }
            })
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($departments, 'Department list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:departments,name',
            'school_id' => 'required|exists:schools,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $academicYear = AcademicYear::where('status_id', StatusEnum::ACTIVE)->first();

        if (!$academicYear) {
            return ApiResponseService::error([], 'There isn`t any active academic year.', 400);
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $data['academic_year_id'] = $academicYear->id;

        $department = Department::create($data);

        $academicContext = AcademicContext::create([
            'school_id' => $department->school_id,
            'academic_year_id' => $department->academic_year_id,
            'department_id' => $department->id,
        ]);

        return ApiResponseService::success($department, 'Department created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $department = Department::query()
            ->with(['school:id,name', 'academicYear:id,title', 'addedBy:id,name'])
            ->withCount('departmentSchoolClassPrices')
            ->findOrFail($id);

        return ApiResponseService::success($department, 'Department retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $department = Department::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department->id)],
            // 'school_id' => 'required|exists:schools,id',
            // 'academic_year_id' => 'required|exists:academic_years,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $department->update($validator->validated());

        return ApiResponseService::success($department, 'Department updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $department = Department::findOrFail($id);
        $department->delete();

        return ApiResponseService::success(null, 'Department deleted successfully');
    }
}
