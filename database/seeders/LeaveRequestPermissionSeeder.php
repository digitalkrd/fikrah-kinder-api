<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use App\Enums\RoleTypeEnum;
use App\Models\PermissionGroup;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class LeaveRequestPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1️⃣ Create the permission group
        $group = PermissionGroup::firstOrCreate([
            'name' => 'leave request',
        ]);

        // 2️⃣ Define the permissions for this group
        $permissions = [
            'view leave request',
            'add leave request',
            'edit leave request',
            'update leave request status',
            'delete leave request',
        ];

        $permissionIds = [];
        foreach ($permissions as $permissionName) {
            $permission = Permission::firstOrCreate([
                'name' => $permissionName,
                'permission_group_id' => $group->id,
            ]);
            $permissionIds[] = $permission->id;
        }

        $roles = Role::query()
            ->whereIn('name', ['admin', 'super_admin'])
            ->orWhereIn('type', [RoleTypeEnum::STAFF->value, RoleTypeEnum::TEACHER->value])
            ->get();

        foreach ($roles as $role) {
            $role->permissions()->syncWithoutDetaching($permissionIds);
        }

        $this->command->info('✅ Leave Request permissions seeded and assigned successfully.');
    }
}
