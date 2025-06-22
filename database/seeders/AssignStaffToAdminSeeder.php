<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Staff;
use App\Models\School;
use App\Enums\RoleEnum;
use App\Enums\StatusEnum;
use App\Models\Department;
use App\Enums\StaffTypeEnum;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class AssignStaffToAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'admin',
            'email' => 'admin@gmail.com',
            'role_id' => RoleEnum::ADMIN->value,
        ]);
        
        $adminUser = User::where('email', 'admin@gmail.com')->first();

        if (!$adminUser) {
            $this->command->error('Admin user not found.');
            return;
        }

        if (Staff::where('user_id', $adminUser->id)->exists()) {
            $this->command->info('Staff entry for admin already exists.');
            return;
        }

        $departmentIds = Department::pluck('id')->toArray();
        $schoolIds = School::pluck('id')->toArray();

        $staff = Staff::create([
            'user_id' => $adminUser->id,
            'full_name' => $adminUser->name,
            'gender' => 'male',
            'start_date' => now()->subYear(),
            'birth_date' => now()->subYears(30),
            'address' => 'Erbil',
            'marital_status' => 'single',
            'status_id' => StatusEnum::ACTIVE->value,
            'salary' => 0,
            'type' => StaffTypeEnum::TEACHER->value,
            'employment_type' => 'Full-time',
            'certificate' => null,
            'specialty' => null,
            'nationality' => 'Kurd',
            'blood_group' => 'A+',
            'added_by' => $adminUser->id,
        ]);

        $staff->departments()->sync($departmentIds);
        $staff->schools()->sync($schoolIds);

        $this->command->info('Admin staff created and assigned to all departments and schools.');
    }
}