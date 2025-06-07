<?php

namespace App\Helpers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class PermissionHelper
{
    /**
     * Check if user has at least one of the given permission names (pipe-separated string).
     * Example: 'create-homework|delete-homework'
     */
    public static function hasPermission(User $user, array $permissions): bool
    {
        if (!$user || !$user->role) return false;

        $userPermissions = $user->role->permissions->pluck('name')->toArray();

        foreach ($permissions as $permission) {
            if (in_array($permission, $userPermissions)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has all of the given permission names (pipe-separated string).
     */
    public static function hasAllPermissions(User $user, array $permissions): bool
    {
        if (!$user || !$user->role) return false;

        $userPermissions = $user->role->permissions->pluck('name')->toArray();

        foreach ($permissions as $permission) {
            if (!in_array($permission, $userPermissions)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if user has at least one of the given permission IDs.
     */
    public static function hasPermissionIds(User $user, array $permissionIds): bool
    {
        if (!$user || !$user->role) return false;

        $userPermissionIds = $user->role->permissions->pluck('id')->toArray();

        foreach ($permissionIds as $pid) {
            if (in_array($pid, $userPermissionIds)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has all of the given permission IDs.
     */
    public static function hasAllPermissionIds(User $user, array $permissionIds): bool
    {
        if (!$user || !$user->role) return false;

        $userPermissionIds = $user->role->permissions->pluck('id')->toArray();

        foreach ($permissionIds as $pid) {
            if (!in_array($pid, $userPermissionIds)) {
                return false;
            }
        }

        return true;
    }
}