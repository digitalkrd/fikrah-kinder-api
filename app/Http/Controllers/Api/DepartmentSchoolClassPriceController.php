<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Enums\RoleEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;
use App\Models\DepartmentSchoolClassPrice;

class DepartmentSchoolClassPriceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'school_class_id' => 'nullable|exists:school_classes,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getDepartmentSchoolClassPriceFilters($user);

        $departmentSchoolClassPrices = DepartmentSchoolClassPrice::query()
            ->with(['department:id,name', 'schoolClass:id,name'])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('id', 'like', "%$search%")
                        ->orWhereHas('department', fn($q) => $q->whereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]))
                        ->orWhereHas('schoolClass', fn($q) => $q->whereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]));
                });
            })
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('department', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->when(!empty($filters['school_class_id']), function ($query) use ($filters) {
                $query->where('school_class_id', $filters['school_class_id']);
            })
            ->whereHas('schoolClass')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($departmentSchoolClassPrices, 'Department school class prices fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'required|exists:departments,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'price' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $departmentSchoolClassPrice = DepartmentSchoolClassPrice::query()
            ->where('department_id', $data['department_id'])
            ->where('school_class_id', $data['school_class_id'])
            ->first();

        if ($departmentSchoolClassPrice) {

            $departmentSchoolClassPrice->update([
                'price' => $data['price'],
            ]);
        } else {
            $departmentSchoolClassPrice = DepartmentSchoolClassPrice::create($data);
        }

        return ApiResponseService::success($departmentSchoolClassPrice->fresh(), 'Department school class price created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getDepartmentSchoolClassPriceFilters($user);

        $departmentSchoolClassPrice = DepartmentSchoolClassPrice::query()
            ->with(['department:id,name', 'schoolClass:id,name'])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('department', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        return ApiResponseService::success($departmentSchoolClassPrice, 'Department school class price retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getDepartmentSchoolClassPriceFilters($user);

        $departmentSchoolClassPrice = DepartmentSchoolClassPrice::query()
            ->with(['department:id,name', 'schoolClass:id,name'])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('department', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'department_id' => ['required', 'exists:departments,id'],
            'school_class_id' => ['required', 'exists:school_classes,id'],
            'price' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $departmentSchoolClassPrice->update($validator->validated());

        return ApiResponseService::success($departmentSchoolClassPrice, 'Department school class price updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getDepartmentSchoolClassPriceFilters($user);

        $departmentSchoolClassPrice = DepartmentSchoolClassPrice::query()
            ->with(['department:id,name', 'schoolClass:id,name'])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('department', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        $departmentSchoolClassPrice->delete();

        return ApiResponseService::success(null, 'Department school class price deleted successfully');
    }

    private function getDepartmentSchoolClassPriceFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }
        // else if ($user->role_id !== RoleEnum::ADMIN->value) {
        //     $isStudent = false;
        //     $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
        //     $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        // } 
        // else {
        //     $isStudent = false;
        //     $departmentId = false;
        //     $schoolId = false;
        // }

        return [$isStudent, $departmentId, $schoolId];
    }
}
