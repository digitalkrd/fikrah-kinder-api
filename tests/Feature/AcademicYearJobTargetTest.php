<?php

namespace Tests\Feature;

use App\Jobs\UpdateAcademicYearJob;
use App\Models\AcademicContext;
use App\Models\User;
use App\Services\AcademicYearStudentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AcademicYearJobTargetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'queue.default' => 'database']);
        DB::purge('sqlite');
        foreach ([
            'action_logs (id INTEGER PRIMARY KEY, user_id INTEGER, added_by INTEGER, action TEXT, note TEXT, old_data TEXT, new_data TEXT, created_at TEXT, updated_at TEXT)',
            'users (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, deleted_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, title TEXT, sort INTEGER, status_id INTEGER, rollover_status TEXT, is_locked BOOLEAN DEFAULT FALSE, deleted_at TEXT, updated_at TEXT)',
            'academic_contexts (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, department_id INTEGER, school_class_id INTEGER, section_id INTEGER, subject_id INTEGER, semester_id INTEGER, created_at TEXT, updated_at TEXT)',
            'activities (id INTEGER PRIMARY KEY, academic_context_id INTEGER, deleted_at TEXT)',
            'students (id INTEGER PRIMARY KEY, school_id INTEGER, deleted_at TEXT)',
            'staff_class_subjects (id INTEGER PRIMARY KEY, academic_context_id INTEGER, staff_id INTEGER, deleted_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('users')->insert(['id' => 1]);
        DB::table('staffs')->insert(['id' => 1, 'user_id' => 1]);
        DB::table('schools')->insert([['id' => 1], ['id' => 4]]);
        DB::table('school_staff')->insert([['school_id' => 1, 'staff_id' => 1], ['school_id' => 4, 'staff_id' => 1]]);
        DB::table('academic_years')->insert([
            ['id' => 5, 'school_id' => 1, 'title' => 'Other school', 'sort' => 2, 'status_id' => 1],
            ['id' => 12, 'school_id' => 4, 'title' => '2025-2026', 'sort' => 1, 'status_id' => 2],
            ['id' => 13, 'school_id' => 4, 'title' => 'Another active year', 'sort' => 9, 'status_id' => 1],
            ['id' => 17, 'school_id' => 4, 'title' => '2026-2027', 'sort' => 2, 'status_id' => 1],
        ]);
        DB::table('academic_contexts')->insert(['id' => 1, 'school_id' => 4, 'academic_year_id' => 12, 'department_id' => 7, 'school_class_id' => 20, 'section_id' => 19, 'subject_id' => 40, 'semester_id' => 50]);
        DB::table('students')->insert([['id' => 100, 'school_id' => 4], ['id' => 200, 'school_id' => 1]]);
    }

    public function test_uses_explicit_school_and_year_and_previous_sort_even_for_multi_school_user(): void
    {
        $service = $this->createMock(AcademicYearStudentService::class);
        $service->expects($this->once())->method('enroll')->willReturnCallback(function ($student, $previous, $new, $operator) {
            $this->assertEquals(100, $student->id);
            $this->assertEquals(12, $previous->id);
            $this->assertEquals(17, $new->id);
            $this->assertEquals(1, $operator);
        });
        (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17))->handle($service);
        $this->assertSame(1, AcademicContext::where('school_id', 4)->where('academic_year_id', 17)->count());
        $this->assertSame(0, AcademicContext::where('academic_year_id', 13)->count());
        $this->assertSame(0, AcademicContext::where('school_id', 1)->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertEquals(0, DB::table('academic_years')->where('id', 17)->value('is_locked'));
        $this->assertSame(1, DB::table('action_logs')->count());
    }

    public function test_cannot_use_a_year_belonging_to_another_school(): void
    {
        $service = $this->createMock(AcademicYearStudentService::class);
        $service->expects($this->never())->method('enroll');
        $this->expectException(ModelNotFoundException::class);
        (new UpdateAcademicYearJob(User::findOrFail(1), 4, 5))->handle($service);
    }

    public function test_does_not_substitute_another_year_if_requested_year_is_no_longer_active(): void
    {
        DB::table('academic_years')->where('id', 17)->update(['status_id' => 2]);
        $this->expectException(ModelNotFoundException::class);
        (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17))->handle($this->createMock(AcademicYearStudentService::class));
    }

    public function test_operator_must_belong_to_requested_school(): void
    {
        DB::table('school_staff')->where('school_id', 4)->delete();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not assigned to the requested school');
        (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17))->handle($this->createMock(AcademicYearStudentService::class));
    }

    public function test_manual_command_queues_exact_ids_on_dedicated_queue(): void
    {
        Queue::fake();
        $this->artisan('academic-year:rollover', ['academic_year_id' => 17, '--school' => 4, '--user' => 1])->assertSuccessful();
        Queue::assertPushed(UpdateAcademicYearJob::class, fn ($job) => $job->schoolId === 4 && $job->academicYearId === 17 && $job->queue === 'academic-year-rollover');
        Queue::assertPushed(UpdateAcademicYearJob::class, 1);
    }

    public function test_invalid_year_command_does_not_queue_any_work(): void
    {
        Queue::fake();
        $this->artisan('academic-year:rollover', ['academic_year_id' => 5, '--school' => 4, '--user' => 1])->assertFailed();
        Queue::assertNothingPushed();
    }

    public function test_failed_rollover_does_not_lock_previous_year_or_keep_partial_work(): void
    {
        $service = $this->createMock(AcademicYearStudentService::class);
        $service->method('enroll')->willThrowException(new \RuntimeException('Enrollment failed'));
        try {
            (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17))->handle($service);
            $this->fail('Expected rollover to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Enrollment failed', $exception->getMessage());
        }
        $this->assertEquals(0, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertSame(0, AcademicContext::where('academic_year_id', 17)->count());
        $this->assertSame(0, DB::table('action_logs')->count());
    }

    public function test_failure_after_lock_update_rolls_back_both_lock_and_rollover(): void
    {
        DB::statement('DROP TABLE action_logs');
        try {
            (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17))->handle($this->createMock(AcademicYearStudentService::class));
            $this->fail('Expected audit failure to abort the transaction.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('action_logs', $exception->getMessage());
        }
        $this->assertEquals(0, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertSame(0, AcademicContext::where('academic_year_id', 17)->count());
    }

    public function test_successful_retry_keeps_source_locked_without_duplicate_lock_log(): void
    {
        \App\Database\AcademicYearLocks::install();
        $job = new UpdateAcademicYearJob(User::findOrFail(1), 4, 17);
        $service = $this->createMock(AcademicYearStudentService::class);
        $job->handle($service);
        $job->handle($service);
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertEquals(0, DB::table('academic_years')->where('id', 17)->value('is_locked'));
        $this->assertSame(1, DB::table('action_logs')->count());
        $this->assertSame(1, AcademicContext::where('academic_year_id', 17)->count());
    }

    public function test_previous_active_year_is_not_locked_by_rollover(): void
    {
        DB::table('academic_years')->where('id', 12)->update(['status_id' => 1]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Deactivate the previous academic year');
        (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17))->handle($this->createMock(AcademicYearStudentService::class));
    }

    private function prepareActivationWorker(): void
    {
        config(['queue.connections.database.connection' => 'sqlite', 'queue.failed.database' => 'sqlite', 'queue.failed.driver' => 'database-uuids']);
        foreach ([
            'jobs (id INTEGER PRIMARY KEY, queue TEXT, payload TEXT, attempts INTEGER, reserved_at INTEGER, available_at INTEGER, created_at INTEGER)',
            'failed_jobs (id INTEGER PRIMARY KEY, uuid TEXT, connection TEXT, queue TEXT, payload TEXT, exception TEXT, failed_at TEXT DEFAULT CURRENT_TIMESTAMP)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, deleted_at TEXT, updated_at TEXT)',
            'department_staff (department_id INTEGER, staff_id INTEGER)',
            'settings (id INTEGER PRIMARY KEY, school_id INTEGER, key TEXT, value TEXT, deleted_at TEXT)',
            'roles (id INTEGER PRIMARY KEY, name TEXT, type TEXT, deleted_at TEXT)',
            'statuses (id INTEGER PRIMARY KEY)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::statement('ALTER TABLE users ADD COLUMN role_id INTEGER');
        DB::statement('ALTER TABLE staffs ADD COLUMN leave_request_balance NUMERIC');
        DB::statement('ALTER TABLE staffs ADD COLUMN remaining_leave_request_balance NUMERIC');
        DB::statement('ALTER TABLE staffs ADD COLUMN updated_at TEXT');
        DB::table('users')->update(['role_id' => 1]);
        DB::table('roles')->insert(['id' => 1, 'name' => 'teacher', 'type' => 'staff']);
        DB::table('statuses')->insert([['id' => 1], ['id' => 2]]);
        DB::table('staffs')->update(['leave_request_balance' => 5, 'remaining_leave_request_balance' => 3]);
        DB::table('settings')->insert(['school_id' => 4, 'key' => 'leave_request_balance', 'value' => '10']);
        DB::table('departments')->insert(['id' => 7, 'school_id' => 4, 'academic_year_id' => 12]);
        DB::table('department_staff')->insert(['department_id' => 7, 'staff_id' => 1]);
        DB::table('academic_years')->where('school_id', 4)->update(['status_id' => 2]);
        DB::table('academic_years')->where('id', 12)->update(['status_id' => 1]);
    }

    private function requestActivation()
    {
        $request = \Illuminate\Http\Request::create('/api/academic-years/update-status', 'POST', ['academic_year_id' => 17, 'status_id' => 1]);
        $request->setUserResolver(fn () => User::findOrFail(1));

        return (new \App\Http\Controllers\Api\AcademicYearController)->updateStatus($request);
    }

    private function runActivationWorker(): void
    {
        \Illuminate\Support\Facades\Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'academic-year-rollover', '--once' => true, '--tries' => 1]);
    }

    public function test_real_queue_keeps_old_year_active_until_success_then_switches_everything_once(): void
    {
        $this->prepareActivationWorker();
        $service = $this->createMock(AcademicYearStudentService::class);
        $service->expects($this->once())->method('enroll')->willReturnCallback(function () {
            $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
            $this->assertEquals(2, DB::table('academic_years')->where('id', 17)->value('status_id'));
            $this->assertEquals(12, DB::table('departments')->value('academic_year_id'));
        });
        $this->app->instance(AcademicYearStudentService::class, $service);
        $this->assertSame(200, $this->requestActivation()->getStatusCode());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertSame(1, DB::table('jobs')->count());
        $this->runActivationWorker();
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 17)->value('status_id'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertSame('completed', DB::table('academic_years')->where('id', 17)->value('rollover_status'));
        $this->assertEquals(17, DB::table('departments')->value('academic_year_id'));
        $this->assertEquals(13, DB::table('staffs')->value('remaining_leave_request_balance'));
        (new UpdateAcademicYearJob(User::findOrFail(1), 4, 17, true, 12))->handle($service);
        $this->assertEquals(13, DB::table('staffs')->value('remaining_leave_request_balance'));
        $this->assertSame(1, DB::table('action_logs')->count());
    }

    public function test_real_worker_failure_keeps_old_year_active_and_marks_request_failed(): void
    {
        $this->prepareActivationWorker();
        $service = $this->createMock(AcademicYearStudentService::class);
        $service->method('enroll')->willThrowException(new \RuntimeException('Test enrollment failure'));
        $this->app->instance(AcademicYearStudentService::class, $service);
        $this->requestActivation();
        $this->runActivationWorker();
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 17)->value('status_id'));
        $this->assertEquals(0, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertSame('failed', DB::table('academic_years')->where('id', 17)->value('rollover_status'));
        $this->assertEquals(12, DB::table('departments')->value('academic_year_id'));
        $this->assertEquals(3, DB::table('staffs')->value('remaining_leave_request_balance'));
        $this->assertSame(0, AcademicContext::where('academic_year_id', 17)->count());
        $this->assertSame(0, DB::table('action_logs')->count());
    }

    public function test_failure_after_activation_updates_rolls_back_year_and_all_side_effects(): void
    {
        $this->prepareActivationWorker();
        DB::statement('DROP TABLE action_logs');
        $this->app->instance(AcademicYearStudentService::class, $this->createMock(AcademicYearStudentService::class));
        $this->requestActivation();
        $this->runActivationWorker();
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 17)->value('status_id'));
        $this->assertEquals(0, DB::table('academic_years')->where('id', 12)->value('is_locked'));
        $this->assertSame('failed', DB::table('academic_years')->where('id', 17)->value('rollover_status'));
        $this->assertEquals(12, DB::table('departments')->value('academic_year_id'));
        $this->assertEquals(3, DB::table('staffs')->value('remaining_leave_request_balance'));
        $this->assertSame(0, AcademicContext::where('academic_year_id', 17)->count());
    }

    public function test_failed_request_can_be_retried_through_activation_without_duplicate_queue_rows(): void
    {
        $this->prepareActivationWorker();
        DB::table('academic_years')->where('id', 17)->update(['rollover_status' => 'failed']);
        $this->assertSame(200, $this->requestActivation()->getStatusCode());
        $this->assertSame('pending', DB::table('academic_years')->where('id', 17)->value('rollover_status'));
        $this->assertSame(200, $this->requestActivation()->getStatusCode());
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
    }
}
