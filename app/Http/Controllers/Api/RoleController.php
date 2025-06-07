<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleEnum;
use App\Models\Role;
use Illuminate\Http\Request;
use App\Models\PermissionGroup;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $roles = Role::query()
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('name', 'like', "%$search%");
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($roles, 'Roles fetched successfully');
    }

    public function getRoleList()
    {
        $roles = Role::query()
            ->select('id', 'name')
            ->whereNotIn('id', [RoleEnum::STUDENT->value])
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($roles, 'Roles list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:roles,name',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $role = Role::create($validator->validated());

        return ApiResponseService::success($role, 'Role created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $role = Role::with('permissions:id,name,permission_group_id')->findOrFail($id);

        return ApiResponseService::success($role, 'Role retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $role = Role::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $role->update($validator->validated());

        return ApiResponseService::success($role, 'Role updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $role = Role::findOrFail($id);
        $role->permissions()->detach();
        $role->delete();

        return ApiResponseService::success(null, 'Role deleted successfully');
    }

    // Assign permissions to role
    public function assignPermissions(Request $request, $id)
    {
        $role = Role::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'permission_ids' => 'required|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $role->permissions()->sync($request->permission_ids);

        return ApiResponseService::success(null, 'Permissions assigned successfully');
    }
}