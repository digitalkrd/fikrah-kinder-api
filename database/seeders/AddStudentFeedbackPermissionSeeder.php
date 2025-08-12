<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use App\Models\PermissionGroup;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class AddStudentFeedbackPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissionGroups = [
            'student feedback' => ['view student feedback', 'add student feedback', 'delete student feedback'],
        ];

        $allPermissionIds = [];

        foreach ($permissionGroups as $groupName => $permissions) {
            $group = PermissionGroup::firstOrCreate(['name' => $groupName]);

            foreach ($permissions as $permissionName) {
                $permission = Permission::firstOrCreate([
                    'name' => $permissionName,
                    'permission_group_id' => $group->id
                ]);

                $allPermissionIds[$groupName][] = $permission->id;
            }
        }

        $roles = [
            'admin' => array_merge(...array_values($allPermissionIds)),
            'student' => array_merge(...array_values($allPermissionIds)),
        ];

        foreach ($roles as $roleName => $permissionIds) {
            $role = Role::firstOrCreate(['name' => $roleName]);
            $role->permissions()->syncWithoutDetaching($permissionIds);
        }
    }
}