<?php

namespace Tests\Feature;

use App\Helpers\AcademicYearScope;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\HomeworkController;
use App\Http\Controllers\Api\StudentActivityController;
use App\Models\Activity;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\ActionLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademicYearIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, status_id INTEGER, deleted_at TEXT)',
            'academic_contexts (id INTEGER PRIMARY KEY, school_id INTEGER, department_id INTEGER, academic_year_id INTEGER, semester_id INTEGER, school_class_id INTEGER, section_id INTEGER, subject_id INTEGER)',
            'activities (id INTEGER PRIMARY KEY, academic_context_id INTEGER, name TEXT, mark NUMERIC, sort INTEGER, added_by INTEGER, is_hidden INTEGER, is_main_mark INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'homeworks (id INTEGER PRIMARY KEY, academic_context_id INTEGER, title TEXT, status_id INTEGER, added_by INTEGER, end_date TEXT, deleted_at TEXT, created_at TEXT)',
            'users (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'students (id INTEGER PRIMARY KEY, school_id INTEGER, department_id INTEGER, current_school_class_id INTEGER, current_section_id INTEGER, full_name TEXT, deleted_at TEXT)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, name TEXT, deleted_at TEXT)',
            'semesters (id INTEGER PRIMARY KEY, department_id INTEGER, name TEXT, deleted_at TEXT)',
            'school_classes (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'sections (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'subjects (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'statuses (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'student_class_subjects (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, deleted_at TEXT)',
            'student_activities (id INTEGER PRIMARY KEY, student_id INTEGER, activity_id INTEGER, subject_id INTEGER, school_class_id INTEGER, mark NUMERIC, added_by INTEGER, created_at TEXT, updated_at TEXT, deleted_at TEXT, UNIQUE(student_id,activity_id,subject_id,school_class_id))',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        foreach (['timetables', 'student_assessments', 'student_feedbacks', 'attendances', 'staff_attendances', 'leave_requests', 'discounts', 'notifications'] as $table) {
            DB::statement('CREATE TABLE '.$table.' (id INTEGER PRIMARY KEY, academic_context_id INTEGER, deleted_at TEXT)');
        }
        DB::table('academic_years')->insert([
            ['id' => 10, 'school_id' => 4, 'status_id' => 2],
            ['id' => 11, 'school_id' => 4, 'status_id' => 1],
            ['id' => 20, 'school_id' => 1, 'status_id' => 1],
        ]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Operator']);
        DB::table('students')->insert(['id' => 100, 'school_id' => 4, 'department_id' => 7, 'current_school_class_id' => 19, 'current_section_id' => 19, 'full_name' => '{"ckb":"Student"}']);
        DB::table('departments')->insert(['id' => 7, 'school_id' => 4, 'academic_year_id' => 11, 'name' => 'Department']);
        DB::table('semesters')->insert(['id' => 50, 'department_id' => 7, 'name' => 'Semester']);
        DB::table('school_classes')->insert(['id' => 19, 'name' => 'Class']);
        DB::table('sections')->insert(['id' => 19, 'name' => 'Section']);
        DB::table('subjects')->insert(['id' => 40, 'name' => 'Subject']);
        DB::table('statuses')->insert(['id' => 1, 'name' => 'Approved']);
        foreach ([1 => 10, 2 => 11, 3 => 20, 4 => 20, 5 => null] as $id => $year) {
            DB::table('academic_contexts')->insert(['id' => $id, 'school_id' => $id === 3 ? 1 : 4, 'department_id' => 7, 'academic_year_id' => $year, 'semester_id' => 50, 'school_class_id' => 19, 'section_id' => 19, 'subject_id' => 40]);
            DB::table('activities')->insert(['id' => $id, 'academic_context_id' => $id, 'name' => 'Exam '.$id, 'mark' => 100, 'sort' => $id, 'added_by' => 1, 'is_hidden' => 0, 'is_main_mark' => 1]);
            DB::table('homeworks')->insert(['id' => $id, 'academic_context_id' => $id, 'title' => 'Homework '.$id, 'status_id' => 1, 'added_by' => 1]);
            foreach (['timetables', 'student_assessments', 'student_feedbacks', 'attendances', 'staff_attendances', 'leave_requests', 'discounts', 'notifications'] as $table) {
                DB::table($table)->insert(['id' => $id, 'academic_context_id' => $id]);
            }
        }
        DB::table('student_class_subjects')->insert([['student_id' => 100, 'academic_context_id' => 1], ['student_id' => 100, 'academic_context_id' => 2]]);
    }

    private function request(array $filters = []): Request
    {
        $user = new User;
        $user->id = 1;
        $user->setRelation('role', new Role(['type' => 'student']));
        $user->setRelation('student', Student::findOrFail(100));
        $request = Request::create('/test', 'GET', $filters);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public static function academicModels(): array
    {
        return array_map(fn ($name) => ['App\\Models\\'.$name], ['Activity', 'Homework', 'Timetable', 'StudentAssessment', 'StudentFeedback', 'Attendance', 'StaffAttendance', 'LeaveRequest', 'Discount', 'Notification']);
    }

    #[DataProvider('academicModels')]
    public function test_year_scope_defaults_to_each_schools_active_year_and_allows_explicit_history(string $model): void
    {
        $this->assertSame([2, 3], AcademicYearScope::apply($model::query())->orderBy('id')->pluck('id')->all());
        $this->assertSame([1], AcademicYearScope::apply($model::query(), 10)->pluck('id')->all());
        $this->assertSame([3], AcademicYearScope::apply($model::query(), 20)->pluck('id')->all());
    }

    public function test_activities_and_dropdown_default_to_active_year_with_explicit_old_year_available(): void
    {
        $controller = new ActivityController;
        $current = $controller->index($this->request())->getData(true)['data']['data'];
        $this->assertSame([2], array_column($current, 'id'));
        $old = $controller->index($this->request(['academic_year_id' => 10]))->getData(true)['data']['data'];
        $this->assertSame([1], array_column($old, 'id'));
        $dropdown = $controller->getActivityList($this->request())->getData(true)['data'];
        $this->assertSame([2], array_column($dropdown, 'id'));
    }

    public function test_homework_list_never_mixes_years_by_default(): void
    {
        $controller = new HomeworkController;
        $current = $controller->index($this->request())->getData(true)['data']['data'];
        $this->assertSame([2], array_column($current, 'id'));
        $old = $controller->index($this->request(['academic_year_id' => 10]))->getData(true)['data']['data'];
        $this->assertSame([1], array_column($old, 'id'));
    }

    public function test_no_active_year_does_not_fall_back_to_old_records(): void
    {
        DB::table('academic_years')->where('school_id', 4)->update(['status_id' => 2]);
        $rows = (new ActivityController)->getActivityList($this->request())->getData(true)['data'];
        $this->assertEmpty($rows);
    }

    public function test_school_wide_yearless_notifications_are_preserved_when_requested_by_scope(): void
    {
        $rows = AcademicYearScope::apply(\App\Models\Notification::query(), null, 'academicContext', true)
            ->whereHas('academicContext', fn ($context) => $context->where('school_id', 4))->orderBy('id')->pluck('id')->all();
        $this->assertSame([2, 5], $rows);
    }

    public function test_new_mark_rejects_old_activity_and_accepts_current_year_activity(): void
    {
        $controller = new StudentActivityController($this->createMock(ActionLogService::class));
        $filters = ['student_id' => 100, 'activity_id' => 1, 'subject_id' => 40, 'mark' => 60];
        $response = $controller->store($this->request($filters));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, DB::table('student_activities')->count());
        $filters['activity_id'] = 2;
        $response = $controller->store($this->request($filters));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(2, DB::table('student_activities')->value('activity_id'));
    }

    public function test_bulk_mark_entry_rejects_old_activity_before_writing_any_marks(): void
    {
        $controller = new StudentActivityController($this->createMock(ActionLogService::class));
        $response = $controller->bulkUpsertStudentActivities($this->request([
            'subject_id' => 40, 'school_class_id' => 19, 'section_id' => 19, 'department_id' => 7,
            'students' => [['student_id' => 100, 'activities' => [['activity_id' => 1, 'mark' => 60]]]],
        ]));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, DB::table('student_activities')->count());
    }

    public function test_previous_year_sort_does_not_block_creating_new_year_activity(): void
    {
        $response = (new ActivityController)->store($this->request(['name' => 'New exam', 'sort' => 1, 'mark' => 100, 'semester_id' => 50, 'department_id' => 7]));
        $this->assertSame(200, $response->getStatusCode());
        $activity = Activity::latest('id')->first();
        $this->assertEquals(11, $activity->academicContext->academic_year_id);
        $this->assertEquals(1, $activity->sort);
    }

    public function test_mark_list_defaults_to_current_year_and_keeps_explicit_history(): void
    {
        foreach ([1, 2] as $activityId) {
            DB::table('student_activities')->insert(['student_id' => 100, 'activity_id' => $activityId, 'subject_id' => 40, 'school_class_id' => 19, 'mark' => 60, 'added_by' => 1]);
        }
        $controller = new StudentActivityController($this->createMock(ActionLogService::class));
        $current = $controller->index($this->request())->getData(true)['data']['data'];
        $old = $controller->index($this->request(['academic_year_id' => 10]))->getData(true)['data']['data'];
        $this->assertSame([2], array_column($current, 'activity_id'));
        $this->assertSame([1], array_column($old, 'activity_id'));
    }

    public function test_bulk_entry_accepts_active_activity_with_current_enrollment(): void
    {
        $logger = $this->createMock(ActionLogService::class);
        $logger->expects($this->once())->method('log');
        $response = (new StudentActivityController($logger))->bulkUpsertStudentActivities($this->request([
            'subject_id' => 40, 'school_class_id' => 19, 'section_id' => 19, 'department_id' => 7,
            'students' => [['student_id' => 100, 'activities' => [['activity_id' => 2, 'mark' => 60]]]],
        ]));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(2, DB::table('student_activities')->value('activity_id'));
    }

    public function test_editing_old_activity_validates_sort_within_its_original_year(): void
    {
        $validator = \Illuminate\Support\Facades\Validator::make(['sort' => 2], [
            'sort' => [\App\Rules\UniqueRule::for('activities', 'sort', $this->request()->user())->ignore(1)],
        ]);
        $this->assertFalse($validator->fails());
    }

    public function test_new_homework_can_reuse_old_year_title_but_not_current_year_title(): void
    {
        $rule = fn () => \App\Rules\UniqueRule::for('homeworks', 'title', $this->request()->user());
        $this->assertFalse(\Illuminate\Support\Facades\Validator::make(['title' => 'Homework 1'], ['title' => [$rule()]])->fails());
        $this->assertTrue(\Illuminate\Support\Facades\Validator::make(['title' => 'Homework 2'], ['title' => [$rule()]])->fails());
    }

    public function test_staff_without_departments_cannot_see_another_schools_activities(): void
    {
        DB::statement('CREATE TABLE staffs (id INTEGER PRIMARY KEY, user_id INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE schools (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE school_staff (staff_id INTEGER, school_id INTEGER)');
        DB::statement('CREATE TABLE department_staff (staff_id INTEGER, department_id INTEGER)');
        DB::table('staffs')->insert(['id' => 1, 'user_id' => 1]);
        DB::table('schools')->insert([['id' => 4], ['id' => 1]]);
        DB::table('school_staff')->insert(['staff_id' => 1, 'school_id' => 4]);
        $user = new User;
        $user->id = 1;
        $user->setRelation('role', new Role(['type' => 'staff']));
        $user->setRelation('staff', \App\Models\Staff::findOrFail(1));
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn () => $user);
        $rows = (new ActivityController)->index($request)->getData(true)['data']['data'];
        $this->assertSame([2], array_column($rows, 'id'));
    }

    public function test_year_scope_handles_eager_loaded_enrollment_and_context_relations(): void
    {
        $student = Student::with(['classSubjects' => fn ($relation) => AcademicYearScope::apply($relation)])->findOrFail(100);
        $this->assertSame([2], $student->classSubjects->pluck('academic_context_id')->all());
        $student = Student::with(['classSubjects.academicContext' => fn ($relation) => AcademicYearScope::context($relation)])->findOrFail(100);
        $this->assertSame([2], $student->classSubjects->pluck('academicContext.id')->filter()->values()->all());
    }

    private function dashboardRequest(): Request
    {
        DB::statement('CREATE TABLE staffs (id INTEGER PRIMARY KEY, user_id INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE schools (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE school_staff (staff_id INTEGER, school_id INTEGER)');
        DB::statement('CREATE TABLE department_staff (staff_id INTEGER, department_id INTEGER)');
        DB::statement('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)');
        DB::statement('ALTER TABLE users ADD COLUMN role_id INTEGER');
        DB::statement('CREATE TABLE expenses (id INTEGER PRIMARY KEY, academic_context_id INTEGER, amount NUMERIC, created_at TEXT, deleted_at TEXT)');
        DB::table('roles')->insert(['id' => 1, 'name' => 'teacher']);
        DB::table('users')->where('id', 1)->update(['role_id' => 1]);
        DB::table('users')->insert(['id' => 2, 'name' => 'Other school staff', 'role_id' => 1]);
        DB::table('staffs')->insert([['id' => 1, 'user_id' => 1], ['id' => 2, 'user_id' => 2]]);
        DB::table('schools')->insert([['id' => 4], ['id' => 1]]);
        DB::table('school_staff')->insert([['staff_id' => 1, 'school_id' => 4], ['staff_id' => 2, 'school_id' => 1]]);
        DB::table('students')->insert(['id' => 200, 'school_id' => 1, 'department_id' => 7]);
        DB::table('homeworks')->update(['status_id' => 7]);
        foreach ([1 => 10, 2 => 20, 3 => 30] as $contextId => $amount) {
            DB::table('expenses')->insert(['academic_context_id' => $contextId, 'amount' => $amount]);
        }
        $permissions = array_map(fn ($name) => new \App\Models\Permission(['name' => $name]), ['view activity', 'view homework', 'view class', 'view subject', 'view expense', 'view staff', 'view student']);
        $role = new Role(['type' => 'staff']);
        $role->setRelation('permissions', collect($permissions));
        $user = new User;
        $user->id = 1;
        $user->setRelation('role', $role);
        $user->setRelation('staff', \App\Models\Staff::findOrFail(1));
        $request = Request::create('/api/dashboards', 'GET');
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_dashboard_without_departments_counts_only_assigned_school_and_active_year(): void
    {
        $request = $this->dashboardRequest();
        $data = (new \App\Http\Controllers\Api\DashboardController)->index($request)->getData(true)['data'];
        $this->assertEquals([
            'homework_count' => 1, 'activity_count' => 1, 'school_class_count' => 1,
            'subject_count' => 1, 'total_expenses' => 20, 'staff_count' => 1, 'student_count' => 1,
        ], $data);
    }

    public function test_dashboard_without_school_assignment_returns_zero_counts(): void
    {
        $request = $this->dashboardRequest();
        DB::table('school_staff')->where('staff_id', 1)->delete();
        $data = (new \App\Http\Controllers\Api\DashboardController)->index($request)->getData(true)['data'];
        foreach ($data as $count) {
            $this->assertEquals(0, $count);
        }
    }

    public function test_dashboard_retains_department_restrictions(): void
    {
        $request = $this->dashboardRequest();
        DB::table('department_staff')->insert(['staff_id' => 1, 'department_id' => 7]);
        DB::table('academic_contexts')->insert(['id' => 6, 'school_id' => 4, 'academic_year_id' => 11, 'department_id' => 8, 'school_class_id' => 99, 'subject_id' => 99]);
        DB::table('activities')->insert(['id' => 6, 'academic_context_id' => 6]);
        DB::table('students')->insert(['id' => 300, 'school_id' => 4, 'department_id' => 8]);
        $data = (new \App\Http\Controllers\Api\DashboardController)->index($request)->getData(true)['data'];
        $this->assertEquals(1, $data['activity_count']);
        $this->assertEquals(1, $data['student_count']);
        $this->assertEquals(1, $data['school_class_count']);
    }

    private function homeworkDueDates(): void
    {
        config(['app.timezone' => 'Asia/Baghdad']);
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-12 23:59:00', 'Asia/Baghdad'));
        DB::table('homeworks')->where('id', 2)->update(['end_date' => '2026-11-11']);
        foreach ([6 => '2026-11-12', 7 => '2026-11-13', 8 => null] as $id => $date) {
            DB::table('homeworks')->insert(['id' => $id, 'academic_context_id' => 2, 'title' => 'Assignment '.$id, 'status_id' => 7, 'added_by' => 1, 'end_date' => $date]);
        }
        DB::statement('CREATE TABLE attachments (id INTEGER PRIMARY KEY, attachable_id INTEGER, attachable_type TEXT, file_path TEXT, deleted_at TEXT)');
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_student_homework_list_hides_expired_items_but_keeps_today_future_and_no_due_date(): void
    {
        $this->homeworkDueDates();
        $data = (new HomeworkController)->index($this->request())->getData(true)['data']['data'];
        $this->assertEqualsCanonicalizing([6, 7, 8], array_column($data, 'id'));
    }

    public function test_staff_can_still_view_expired_homework(): void
    {
        $this->homeworkDueDates();
        $request = $this->dashboardRequest();
        $data = (new HomeworkController)->index($request)->getData(true)['data']['data'];
        $this->assertEqualsCanonicalizing([2, 6, 7, 8], array_column($data, 'id'));
    }

    public function test_student_cannot_open_expired_homework_by_id(): void
    {
        $this->homeworkDueDates();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new HomeworkController)->show($this->request(), '2');
    }

    public function test_homework_expires_after_due_day_in_application_timezone(): void
    {
        $this->homeworkDueDates();
        $this->assertSame(200, (new HomeworkController)->show($this->request(), '6')->getStatusCode());
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-13 00:00:00', 'Asia/Baghdad'));
        $data = (new HomeworkController)->index($this->request())->getData(true)['data']['data'];
        $this->assertEqualsCanonicalizing([7, 8], array_column($data, 'id'));
    }

    public function test_student_feed_homework_hides_expired_items(): void
    {
        $this->homeworkDueDates();
        $controller = new \App\Http\Controllers\Api\StudentFeedController;
        $method = new \ReflectionMethod($controller, 'getHomework');
        $data = $method->invoke($controller, [], true, 7, 4, Student::findOrFail(100), collect([40]));
        $this->assertEqualsCanonicalizing([6, 7, 8], $data->pluck('id')->all());
    }
}
