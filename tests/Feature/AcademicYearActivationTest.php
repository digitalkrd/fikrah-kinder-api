<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AcademicYearController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicYearActivationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'queue.connections.database.connection' => 'sqlite']);
        DB::purge('sqlite');
        foreach ([
            'jobs (id INTEGER PRIMARY KEY, queue TEXT, payload TEXT, attempts INTEGER, reserved_at INTEGER, available_at INTEGER, created_at INTEGER)',
            'department_staff (department_id INTEGER, staff_id INTEGER)',
            'statuses (id INTEGER PRIMARY KEY)',
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, sort INTEGER, status_id INTEGER, rollover_status TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, deleted_at TEXT, updated_at TEXT)',
            'settings (id INTEGER PRIMARY KEY, school_id INTEGER, key TEXT, value TEXT, deleted_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, leave_request_balance NUMERIC, remaining_leave_request_balance NUMERIC, deleted_at TEXT, updated_at TEXT)',
            'roles (id INTEGER PRIMARY KEY, name TEXT, type TEXT, deleted_at TEXT)',
            'users (id INTEGER PRIMARY KEY, role_id INTEGER, deleted_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('statuses')->insert([['id' => 1], ['id' => 2]]);
        DB::table('academic_years')->insert([
            ['id' => 5, 'school_id' => 1, 'sort' => 2, 'status_id' => 2],
            ['id' => 12, 'school_id' => 4, 'sort' => 1, 'status_id' => 1],
            ['id' => 20, 'school_id' => 4, 'sort' => 2, 'status_id' => 2],
        ]);
        DB::table('departments')->insert([
            ['id' => 7, 'school_id' => 4, 'academic_year_id' => 12],
            ['id' => 8, 'school_id' => 1, 'academic_year_id' => 5],
        ]);
        DB::table('schools')->insert(['id' => 4]);
        DB::table('roles')->insert(['id' => 1, 'name' => 'teacher', 'type' => 'staff']);
        DB::table('users')->insert(['id' => 1, 'role_id' => 1]);
        DB::table('staffs')->insert(['id' => 1, 'user_id' => 1, 'leave_request_balance' => 5, 'remaining_leave_request_balance' => 3]);
        DB::table('department_staff')->insert(['department_id' => 7, 'staff_id' => 1]);
        DB::table('school_staff')->insert(['school_id' => 4, 'staff_id' => 1]);
        DB::table('settings')->insert(['school_id' => 4, 'key' => 'leave_request_balance', 'value' => '10']);
    }

    private function activate(int $yearId)
    {
        $user = User::findOrFail(1);
        $request = Request::create('/api/academic-years/update-status', 'POST', ['academic_year_id' => $yearId, 'status_id' => 1]);
        $request->setUserResolver(fn () => $user);

        return (new AcademicYearController)->updateStatus($request);
    }

    public function test_wrong_school_year_is_rejected_without_changing_departments_or_active_year(): void
    {
        $this->assertSame(404, $this->activate(5)->getStatusCode());
        $this->assertEquals(12, DB::table('departments')->where('id', 7)->value('academic_year_id'));
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(3, DB::table('staffs')->where('id', 1)->value('remaining_leave_request_balance'));
    }

    public function test_activation_stays_pending_without_worker_and_repeat_queues_only_once(): void
    {
        $this->assertSame(200, $this->activate(20)->getStatusCode());
        $this->assertEquals(12, DB::table('departments')->where('id', 7)->value('academic_year_id'));
        $this->assertEquals(5, DB::table('departments')->where('id', 8)->value('academic_year_id'));
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(3, DB::table('staffs')->where('id', 1)->value('remaining_leave_request_balance'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 20)->value('status_id'));
        $this->assertSame('pending', DB::table('academic_years')->where('id', 20)->value('rollover_status'));
        $this->assertSame(200, $this->activate(20)->getStatusCode());
        $this->assertEquals(3, DB::table('staffs')->where('id', 1)->value('remaining_leave_request_balance'));
        $this->assertSame(1, DB::table('jobs')->where('queue', 'academic-year-rollover')->count());
    }

    public function test_pending_request_rejects_another_year_for_the_same_school(): void
    {
        $this->activate(20);
        DB::table('academic_years')->insert(['id' => 21, 'school_id' => 4, 'sort' => 3, 'status_id' => 2]);
        $this->assertSame(409, $this->activate(21)->getStatusCode());
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
    }

    public function test_school_eleven_activation_queues_exact_school_year_and_user(): void
    {
        DB::table('school_staff')->update(['school_id' => 11]);
        DB::table('schools')->where('id', 4)->update(['id' => 11]);
        DB::table('departments')->where('id', 7)->update(['school_id' => 11]);
        DB::table('academic_years')->whereIn('id', [12, 20])->update(['school_id' => 11]);
        \Illuminate\Support\Facades\Queue::fake();
        $this->assertSame(200, $this->activate(20)->getStatusCode());
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\UpdateAcademicYearJob::class, fn ($job) => $job->schoolId === 11 && $job->academicYearId === 20 && $job->user->id === 1 && $job->queue === 'academic-year-rollover' && $job->connection === 'database' && $job->afterCommit === false && $job->activateYear && $job->sourceYearId === 12);
        $this->activate(20);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\UpdateAcademicYearJob::class, 1);
    }

    public function test_queue_insertion_failure_rolls_back_activation_and_leave_balance(): void
    {
        DB::statement('DROP TABLE jobs');
        try {
            $this->activate(20);
            $this->fail('Expected queue insertion to fail.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('jobs', $exception->getMessage());
        }
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 20)->value('status_id'));
        $this->assertEquals(12, DB::table('departments')->where('id', 7)->value('academic_year_id'));
        $this->assertEquals(3, DB::table('staffs')->where('id', 1)->value('remaining_leave_request_balance'));
    }

    public function test_outer_transaction_rollback_removes_activation_and_queued_job_together(): void
    {
        DB::beginTransaction();
        $this->assertSame(200, $this->activate(20)->getStatusCode());
        $this->assertSame(1, DB::table('jobs')->count());
        DB::rollBack();
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
    }

    public function test_sort_gap_is_rejected_without_activating_or_queuing(): void
    {
        DB::table('academic_years')->where('id', 20)->update(['sort' => 4]);
        $this->assertSame(409, $this->activate(20)->getStatusCode());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
    }

    public function test_initial_year_activation_has_no_rollover_source_and_queues_nothing(): void
    {
        DB::table('academic_years')->where('id', 12)->update(['status_id' => 2]);
        $this->assertSame(200, $this->activate(12)->getStatusCode());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_separate_queue_database_is_rejected_before_activation_changes(): void
    {
        config(['queue.connections.database.connection' => 'other_database']);
        $this->assertSame(409, $this->activate(20)->getStatusCode());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(12, DB::table('departments')->where('id', 7)->value('academic_year_id'));
    }

    public function test_pending_activation_cannot_be_deactivated_before_worker_completes(): void
    {
        $this->activate(20);
        $request = Request::create('/api/academic-years/update-status', 'POST', ['academic_year_id' => 20, 'status_id' => 2]);
        $request->setUserResolver(fn () => User::findOrFail(1));
        $this->assertSame(409, (new AcademicYearController)->updateStatus($request)->getStatusCode());
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
    }
}
