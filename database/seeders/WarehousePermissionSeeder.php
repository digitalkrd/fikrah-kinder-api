<?php

namespace Database\Seeders;

use App\Enums\RoleTypeEnum;
use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class WarehousePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create the permission group
        $group = PermissionGroup::firstOrCreate([
            'name' => 'warehouse',
        ]);

        // Define the permissions for this group
        $permissions = [
            'view warehouse',
            'add warehouse',
            'edit warehouse',
            'delete warehouse',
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
            ->get();

        foreach ($roles as $role) {
            $role->permissions()->syncWithoutDetaching($permissionIds);
        }

        $this->command->info('Warehouse permissions seeded and assigned successfully.');
    }
}
