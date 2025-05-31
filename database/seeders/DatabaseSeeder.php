<?php

namespace Database\Seeders;


// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Enums\StatusEnum;

use App\Models\{
    AcademicYear,
    User,
    ActionLog,
    Activity,
    AssessmentDetail,
    Attendance,
    ClassSection,
    Department,
    Guardian,
    Homework,
    Language,
    Notification,
    Religion,
    School,
    SchoolClass,
    SchoolType,
    Section,
    Semester,
    Setting,
    Shift,
    Staff,
    StaffClassSubject,
    Status,
    Student,
    StudentActivity,
    StudentAssessment,
    StudentClassSubject,
    Subject
};

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'admin',
            'email' => 'admin@gmail.com',
        ]);

        foreach (StatusEnum::cases() as $status) {
            Status::create([
                'name' => strtolower($status->name),
            ]);
        }

        SchoolType::factory(2)->create();
        ActionLog::factory(10)->create();
        Activity::factory(10)->create();
        Attendance::factory(10)->create();
        ClassSection::factory(10)->create();
        Department::factory(5)->create();
        Guardian::factory(10)->create();
        Homework::factory(10)->create();
        Language::factory(5)->create();
        Notification::factory(10)->create();
        Religion::factory(4)->create();
        School::factory(3)->create();
        SchoolClass::factory(5)->create();
        Section::factory(5)->create();
        Semester::factory(2)->create();
        Setting::factory(1)->create();
        Shift::factory(3)->create();
        Staff::factory(10)->create();
        StaffClassSubject::factory(20)->create();
        Student::factory(20)->create();
        StudentActivity::factory(15)->create();
        StudentAssessment::factory(15)->create();
        AssessmentDetail::factory(20)->create();
        StudentClassSubject::factory(20)->create();
        Subject::factory(10)->create();
        AcademicYear::factory(2)->create();
    }
}
