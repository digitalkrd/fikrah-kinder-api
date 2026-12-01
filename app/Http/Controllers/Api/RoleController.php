<?php

namespace App\Http\Controllers\Api;

use App\Models\Role;
use App\Enums\RoleEnum;
use App\Rules\UniqueRule;
use App\Enums\RoleTypeEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\PermissionGroup;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class RoleController extends Controller
{
    /**
     * School admins must never be able to create or rename a role to the
     * platform super admin role, which unlocks cross-school endpoints.
     */
    private static function reservedNameRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (is_string($value) && strtolower(trim($value)) === UtilityHelper::SUPER_ADMIN_ROLE) {
                $fail(__('validation.not_in', ['attribute' => $attribute]));
            }
        };
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $roles = Role::query()
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]);
                });
            })
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('name', '!=', 'super_admin')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($roles, 'Roles fetched successfully');
    }

    public function getRoleList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'nullable|string|in:student,staff,teacher',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $roles = Role::query()
            ->select('id', 'name', 'type')
            ->when(isset($filters['type']), function ($query) use ($filters) {
                if ($filters['type'] === 'staff') {
                    // Return both staff and teacher roles
                    $query->whereIn('type', ['staff', 'teacher']);
                } else {
                    $query->where('type', $filters['type']);
                }
            })
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('name', '!=', 'super_admin')
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($roles, 'Roles list fetched successfully');
    }

    public function getRoleTypes()
    {
        $roleTypes = RoleTypeEnum::values();

        return ApiResponseService::success($roleTypes, 'Role types fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', self::reservedNameRule(), UniqueRule::for('roles', 'name', $request->user())],
            'type' => 'required|string|in:student,staff,teacher',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $data['school_id'] = $schoolId;

        $role = Role::create($data);

        return ApiResponseService::success($role, 'Role created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $role = Role::query()
            ->with('permissions:id,name,permission_group_id')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('name', '!=', 'super_admin')
            ->findOrFail($id);

        return ApiResponseService::success($role, 'Role retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $role = Role::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('name', '!=', 'super_admin')
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', self::reservedNameRule(), UniqueRule::for('roles', 'name', $request->user())->ignore($role->id)],
            'type' => 'required|string|in:student,staff,teacher',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $role->update($validator->validated());

        return ApiResponseService::success($role, 'Role updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $role = Role::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('name', '!=', 'super_admin')
            ->findOrFail($id);

        $role->permissions()->detach();
        $role->delete();

        return ApiResponseService::success(null, 'Role deleted successfully');
    }

    // Assign permissions to role
    public function assignPermissions(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $role = Role::query()
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('school_id', $schoolId);
                } else {
                    $query->whereIn('school_id', $schoolId);
                }
            })
            ->where('name', '!=', 'super_admin')
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'permission_ids' => 'required|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $role->permissions()->sync($request->permission_ids);

        return ApiResponseService::success(null, 'Permissions assigned successfully');
    }
}
