<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleEnum;
use App\Models\Student;
use App\Rules\UniqueRule;
use App\Models\SchoolClass;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class SchoolClassController extends Controller
{
    /**
     * Display a paginated listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $classes = SchoolClass::query()
            ->with(['status:id,name', 'addedBy:id,name', 'department:id,name'])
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

        return ApiResponseService::success($classes, 'School classes fetched successfully');
    }

    public function getSchoolClassList(Request $request)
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

        $schoolClasses = SchoolClass::query()
            ->select('id', 'name')
            ->orderByDesc('created_at')
            // ->when($departmentId, function ($query) use ($departmentId, $isStudent) {
            //     $query->whereHas('departmentSchoolClassPrices', function ($q) use ($departmentId, $isStudent) {
            //         if ($isStudent) {
            //             $q->where('department_id', $departmentId);
            //         } else {
            //             $q->whereIn('department_id', $departmentId);
            //         }
            //     });
            // })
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
            ->get();

        return ApiResponseService::success($schoolClasses, 'School Class list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            //'name' => ['required', 'string', 'max:255', UniqueRule::for('school_classes', 'name', $request->user())],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('school_classes')->where(function ($query) use ($request) {
                    return $query->where('department_id', $request->department_id)
                        ->whereNull('deleted_at');
                }),
            ],
            'sort' => ['required', 'integer', UniqueRule::for('school_classes', 'sort', $request->user())],
            'status_id' => 'required|exists:statuses,id',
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

        $class = SchoolClass::create($data);

        return ApiResponseService::success($class, 'School class created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $class = SchoolClass::query()
            ->with(['status:id,name', 'addedBy:id,name', 'department:id,name'])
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

        return ApiResponseService::success($class, 'School class retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $class = SchoolClass::query()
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
                Rule::unique('school_classes')
                    ->where(function ($query) use ($request) {
                        return $query->where('department_id', $request->department_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($class->id),
            ],
            'sort' => ['required', 'integer', UniqueRule::for('school_classes', 'sort', $request->user())->ignore($class->id)],
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $class->update($validator->validated());

        return ApiResponseService::success($class, 'School class updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $class = SchoolClass::query()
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
        $studentsCount = Student::where('current_school_class_id', $class->id)->count();

        if ($studentsCount > 0) {
            return ApiResponseService::error(
                [],
                'Cannot delete class: it is assigned to students.',
                400
            );
        }
        $class->delete();

        return ApiResponseService::success(null, 'School class deleted successfully');
    }
}
