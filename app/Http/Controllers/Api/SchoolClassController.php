<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleEnum;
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

        $classes = SchoolClass::query()
            ->with(['status:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($classes, 'School classes fetched successfully');
    }

    public function getSchoolClassList(Request $request)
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

        $schoolClasses = SchoolClass::query()
            ->select('id', 'name')
            ->orderByDesc('created_at')
            ->when($departmentId, function ($query) use ($departmentId, $isStudent) {
                $query->whereHas('departmentSchoolClassPrices', function ($q) use ($departmentId, $isStudent) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId);
                    } else {
                        $q->whereIn('department_id', $departmentId);
                    }
                });
            })
            ->get();

        return ApiResponseService::success($schoolClasses, 'School Class list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:school_classes,name',
            'sort' => 'required|integer|unique:school_classes,sort',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $class = SchoolClass::create($data);

        return ApiResponseService::success($class, 'School class created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $class = SchoolClass::with(['status:id,name', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($class, 'School class retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $class = SchoolClass::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('school_classes', 'name')->ignore($class->id)],
            'sort' => ['required', 'integer', Rule::unique('school_classes', 'sort')->ignore($class->id)],
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $class->update($validator->validated());

        return ApiResponseService::success($class, 'School class updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $class = SchoolClass::findOrFail($id);
        $class->delete();

        return ApiResponseService::success(null, 'School class deleted successfully');
    }
}
