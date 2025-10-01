<?php

namespace Database\Seeders;

use App\Enums\RoleTypeEnum;
use App\Models\Role;
use App\Models\Permission;
use App\Models\PermissionGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('TRUNCATE TABLE role_permission, permissions, permission_groups, roles RESTART IDENTITY CASCADE');

        $permissionGroups = [
            'activity' => ['view activity', 'add activity', 'edit activity', 'delete activity'],
            'homework' => ['view homework', 'add homework', 'edit homework', 'update homework status', 'delete homework'],
            'attendance' => ['view attendance', 'add attendance', 'edit attendance', 'delete attendance'],
            'staff attendance' => ['view staff attendance', 'add staff attendance', 'edit staff attendance', 'delete staff attendance'],
            'class' => ['view class', 'add class', 'edit class', 'delete class'],
            'subject' => ['view subject', 'add subject', 'edit subject', 'delete subject'],
            'section' => ['view section', 'add section', 'edit section', 'delete section'],
            'staff' => ['view staff', 'add staff', 'edit staff', 'delete staff', 'assign staff class', 'assign staff subject', 'edit salary details'],
            'student' => ['view student', 'add student', 'edit student', 'delete student', 'assign student class', 'assign student subject'],
            'setting' => ['view setting', 'add setting', 'edit setting', 'delete setting'],
            'academic year' => ['view academic year', 'add academic year', 'edit academic year', 'delete academic year'],
            'department' => ['view department', 'add department', 'edit department', 'delete department'],
            'notification' => ['view notification', 'add notification', 'edit notification', 'delete notification'],
            'semester' => ['view semester', 'add semester', 'edit semester', 'delete semester'],
            'student activity' => ['view student activity', 'add student activity', 'edit student activity', 'delete student activity'],
            'student assessment' => ['view student assessment', 'view each student assessment', 'add student assessment', 'edit student assessment', 'delete student assessment'],
            'role' => ['view role', 'add role', 'edit role', 'delete role', 'assign permission'],
            'timetable' => ['view timetable', 'add timetable', 'edit timetable', 'delete timetable'],
            'expense' => ['view expense', 'add expense', 'edit expense', 'delete expense'],
            'expense type' => ['view expense type', 'add expense type', 'edit expense type', 'delete expense type'],
            'department class price' => ['view department class price', 'add department class price', 'edit department class price', 'delete department class price'],
            'discount' => ['view discount', 'add discount', 'edit discount', 'delete discount'],
            'fee type' => ['view fee type', 'add fee type', 'edit fee type', 'delete fee type'],
            'student fee transaction' => ['view student fee transaction', 'add student fee transaction', 'edit student fee transaction', 'delete student fee transaction'],
            'profit fee transaction' => ['view profit fee transaction', 'add profit fee transaction', 'edit profit fee transaction', 'delete profit fee transaction'],
            'dashboard' => ['view dashboard'],
            'staff salary transaction' => ['view staff salary transaction', 'add staff salary transaction', 'edit staff salary transaction', 'delete staff salary transaction'],
            'quality assurance' => ['view quality assurance', 'add quality assurance', 'edit quality assurance', 'delete quality assurance'],
            'student feedback' => ['view student feedback', 'add student feedback', 'delete student feedback'],
            'leave request' => ['view leave request', 'add leave request', 'edit leave request', 'update leave request status', 'delete leave request'],
            'student result' => ['view student result', 'view each student result'],
            'student portal' => ['view student homework', 'view student timetable', 'view student attendance', 'view mark result', 'view assessment'],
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
            'super_admin' => array_merge(...array_values($allPermissionIds)),
            'teacher' => array_merge(
                $allPermissionIds['homework'] ?? [],
                $allPermissionIds['attendance'] ?? [],
                $allPermissionIds['dashboard'] ?? [],
                $allPermissionIds['student result'] ?? [],
                $allPermissionIds['leave request'] ?? [],
            ),
            'student' => array_merge(
                $allPermissionIds['student portal'] ?? [],
            ),
            'management' => array_merge(
                $allPermissionIds['student'] ?? [],
                $allPermissionIds['activity'] ?? [],
                $allPermissionIds['academic year'] ?? [],
                $allPermissionIds['notification'] ?? [],
                $allPermissionIds['timetable'] ?? [],
                $allPermissionIds['student activity'] ?? [],
                $allPermissionIds['student assessment'] ?? [],
                $allPermissionIds['dashboard'] ?? [],
                $allPermissionIds['student result'] ?? [],
                $allPermissionIds['leave request'] ?? [],
            ),
            'accountant' => array_merge(
                $allPermissionIds['expense'] ?? [],
                $allPermissionIds['expense type'] ?? [],
                $allPermissionIds['timetable'] ?? [],
                $allPermissionIds['department class price'] ?? [],
                $allPermissionIds['discount'] ?? [],
                $allPermissionIds['fee type'] ?? [],
                $allPermissionIds['student fee transaction'] ?? [],
                $allPermissionIds['profit fee transaction'] ?? [],
                $allPermissionIds['dashboard'] ?? [],
                $allPermissionIds['student result'] ?? [],
                $allPermissionIds['leave request'] ?? [],
            ),
            'hr' => array_merge(
                $allPermissionIds['attendance'] ?? [],
                $allPermissionIds['staff attendance'] ?? [],
                $allPermissionIds['timetable'] ?? [],
                $allPermissionIds['dashboard'] ?? [],
                $allPermissionIds['leave request'] ?? [],
            ),
        ];

        foreach ($roles as $roleName => $permissionIds) {
            $roleData = [
                'name' => $roleName
            ];
            $roleData['type'] = match ($roleName) {
                'student' => RoleTypeEnum::STUDENT->value,
                'teacher' => RoleTypeEnum::TEACHER->value,
                default   => RoleTypeEnum::STAFF->value,
            };

            $role = Role::firstOrCreate($roleData);
            $role->permissions()->sync($permissionIds);
        }
    }
}
