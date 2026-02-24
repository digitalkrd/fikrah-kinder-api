<?php

namespace App\Http\Controllers\Api;

use App\Enums\WarehouseCategoryEnum;
use App\Enums\WarehouseItemTypeEnum;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\ApiResponseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;

class WarehouseController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_type' => ['nullable', new Enum(WarehouseItemTypeEnum::class)],
            'category' => ['nullable', new Enum(WarehouseCategoryEnum::class)],
            'status_id' => ['nullable', 'integer', 'exists:statuses,id'],
            'staff_id' => ['nullable', 'integer', 'exists:staffs,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $warehouses = Warehouse::query()
            ->with([
                'department:id,name',
                'status:id,name',
                'addedBy:id,name',
                'staff:id,full_name'
            ])
            ->when($search, function ($q) use ($search) {

                $searchTerm = strtolower($search);

                $q->where(function ($inner) use ($searchTerm) {
                    $inner->where('id', 'like', "%$searchTerm%")
                        ->orWhereRaw('LOWER(item_name) LIKE ?', ["%$searchTerm%"]);
                });
            })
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
            ->when(isset($filters['status_id']), fn($q) => $q->where('status_id', $filters['status_id']))
            ->when(isset($filters['staff_id']), fn($q) => $q->where('staff_id', $filters['staff_id']))
            ->when(isset($filters['item_type']), fn($q) => $q->where('item_type', $filters['item_type']))
            ->when(isset($filters['category']), fn($q) => $q->where('category', $filters['category']))
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->through(function ($warehouse) {
                $warehouse->item_type = $warehouse->item_type ? WarehouseItemTypeEnum::fromValue($warehouse->item_type) : null;
                $warehouse->category = $warehouse->category ? WarehouseCategoryEnum::fromValue($warehouse->category) : null;
                return $warehouse;
            });

        return ApiResponseService::success($warehouses, 'Warehouses fetched successfully');
    }

    public function getItemTypeList()
    {
        $itemTypes = WarehouseItemTypeEnum::values();

        return ApiResponseService::success($itemTypes, 'Warehouse item types fetched successfully');
    }

    public function getCategoryList()
    {
        $categories = WarehouseCategoryEnum::values();

        return ApiResponseService::success($categories, 'Warehouse categories fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_name' => ['required', 'string', 'max:255'],
            'item_type' => ['required', new Enum(WarehouseItemTypeEnum::class)],
            'category' => ['nullable', new Enum(WarehouseCategoryEnum::class)],
            'location' => ['nullable', 'string'],
            'status_id' => ['required', 'integer', 'exists:statuses,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'available_quantity' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer', 'exists:staffs,id'],
            'price' => ['nullable', 'numeric'],
            'purchase_date' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['added_by'] = $user->id;
        $data['school_id'] = $schoolId;

        $warehouse = Warehouse::create($data);

        return ApiResponseService::success($warehouse, 'Warehouse created successfully');
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $warehouse = Warehouse::query()
            ->with([
                'department:id,name',
                'status:id,name',
                'addedBy:id,name',
                'staff:id,full_name'
            ])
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

        return ApiResponseService::success($warehouse, 'Warehouse retrieved successfully');
    }

    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $warehouse = Warehouse::query()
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
            'item_name' => ['required', 'string', 'max:255'],
            'item_type' => ['required', new Enum(WarehouseItemTypeEnum::class)],
            'category' => ['nullable', new Enum(WarehouseCategoryEnum::class)],
            'location' => ['nullable', 'string'],
            'status_id' => ['required', 'integer', 'exists:statuses,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'available_quantity' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer', 'exists:staffs,id'],
            'price' => ['nullable', 'numeric'],
            'purchase_date' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $warehouse->update($validator->validated());

        return ApiResponseService::success($warehouse, 'Warehouse updated successfully');
    }

    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $warehouse = Warehouse::query()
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

        $warehouse->delete();

        return ApiResponseService::success(null, 'Warehouse deleted successfully');
    }
}
