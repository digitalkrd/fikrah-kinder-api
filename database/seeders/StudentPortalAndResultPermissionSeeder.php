<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use App\Models\PermissionGroup;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class StudentPortalAndResultPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissionGroups = [
            'student result' => [
                'view student result',
                'view each student result',
            ],
            'student portal' => [
                'view student homework',
                'view student timetable',
                'view student attendance',
                'view mark result',
                'view assessment',
            ],
        ];

        $allPermissionIds = [];

        foreach ($permissionGroups as $groupName => $permissions) {
            $group = PermissionGroup::firstOrCreate(['name' => $groupName]);

            foreach ($permissions as $permissionName) {
                $permission = Permission::firstOrCreate([
                    'name' => $permissionName,
                    'permission_group_id' => $group->id,
                ]);

                $allPermissionIds[$groupName][] = $permission->id;
            }
        }

        // Handle student assessment (only "view each student assessment")
        $studentAssessmentGroup = PermissionGroup::firstOrCreate(['name' => 'student assessment']);
        $viewEachAssessment = Permission::firstOrCreate([
            'name' => 'view each student assessment',
            'permission_group_id' => $studentAssessmentGroup->id,
        ]);
        $allPermissionIds['student assessment'][] = $viewEachAssessment->id;

        // Assign to roles
        $roles = [
            'super_admin' => array_merge(
                $allPermissionIds['student result'] ?? [],
                $allPermissionIds['student assessment'] ?? []
            ),
            'admin' => array_merge(
                $allPermissionIds['student result'] ?? [],
                $allPermissionIds['student assessment'] ?? []
            ),
            'super_admin' => array_merge(
                $allPermissionIds['student result'] ?? [],
                $allPermissionIds['student assessment'] ?? []
            ),
            'student' => $allPermissionIds['student portal'] ?? [],
        ];

        foreach ($roles as $roleName => $permissionIds) {
            $role = Role::where('name', $roleName)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching($permissionIds);
            }
        }
    }
}
