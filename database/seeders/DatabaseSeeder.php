<?php

namespace Database\Seeders;


// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

use App\Enums\RoleEnum;
use Illuminate\Database\Seeder;
use App\Enums\StatusEnum;

use App\Models\{
    AcademicContext,
    AcademicYear,
    User,
    ActionLog,
    Activity,
    AssessmentDetail,
    Attendance,
    ClassSection,
    Department,
    DepartmentSchoolClassPrice,
    ExpectedPaymentPercentage,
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
    StaffAttendance,
    StaffClassSubject,
    Status,
    Student,
    StudentActivity,
    StudentAssessment,
    StudentClassSubject,
    Subject,
    Timetable,
    Expense,
    ExpenseType,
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
            'role_id' => RoleEnum::ADMIN->value,
        ]);

        foreach (StatusEnum::cases() as $status) {
            Status::create([
                'name' => strtolower($status->name),
            ]);
        }

        $this->call(PermissionSeeder::class);

        SchoolType::factory(2)->create();
        ExpenseType::factory(2)->create();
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
        Staff::factory()->count(10)->create()->each(function ($staff) {
            $departmentIds = Department::inRandomOrder()->take(rand(1, 3))->pluck('id');
            $schoolIds = School::inRandomOrder()->take(rand(1, 2))->pluck('id');
            $staff->departments()->attach($departmentIds);
            $staff->schools()->attach($schoolIds);
        });

        StaffClassSubject::factory(10)->create();
        Student::factory(20)->create();
        StudentActivity::factory(15)->create();
        StudentAssessment::factory(5)->create();
        AssessmentDetail::factory(10)->create();
        StudentClassSubject::factory(10)->create();
        Subject::factory(10)->create();
        AcademicYear::factory(2)->create();
        Timetable::factory(5)->create();
        StaffAttendance::factory(5)->create();
        Expense::factory(10)->create();
        DepartmentSchoolClassPrice::factory(5)->create();
        ExpectedPaymentPercentage::factory(5)->create();

        $this->call(LanguageSeeder::class);
        $this->call(ChangeNotificationKurdishKeySeeder::class);
        $this->call(FeeTypeSeeder::class);
        $this->call(SettingSeeder::class);
        $this->call(StatusSeeder::class);
        $this->call(AssignStaffToAdminSeeder::class);
        $this->call(SemesterSortSeeder::class);
        $this->call(AcademicYearSortSeeder::class);
        $this->call(AssignTheoryToSubjectsSeeder::class);
        $this->call(FillSchoolAndDepartmentIdSeeder::class);
        $this->call(FeedbackQuestionSeeder::class);
        $this->call(AddStudentFeedbackPermissionSeeder::class);
    }
}