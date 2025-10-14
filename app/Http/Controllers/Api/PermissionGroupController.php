<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Models\PermissionGroup;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;

class PermissionGroupController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->get('search');
        $user = $request->user();
        $roleId = $user->role_id;

        $groups = PermissionGroup::query()
            ->with(['permissions' => function ($query) use ($roleId) {
                $query->whereHas('roles', function ($q) use ($roleId) {
                    $q->where('role_id', $roleId);
                });
            }])
            ->whereHas('permissions.roles', function ($q) use ($roleId) {
                $q->where('role_id', $roleId);
            })
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('name', 'like', "%$search%");
                })
            )
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($groups, 'Permission groups with permissions fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
