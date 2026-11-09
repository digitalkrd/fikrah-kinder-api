<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AcademicYearController;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicYearActivationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'statuses (id INTEGER PRIMARY KEY)',
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, status_id INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, deleted_at TEXT, updated_at TEXT)',
            'settings (id INTEGER PRIMARY KEY, school_id INTEGER, key TEXT, value TEXT, deleted_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, leave_request_balance NUMERIC, remaining_leave_request_balance NUMERIC, deleted_at TEXT, updated_at TEXT)',
            'roles (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'users (id INTEGER PRIMARY KEY, role_id INTEGER, deleted_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('statuses')->insert([['id' => 1], ['id' => 2]]);
        DB::table('academic_years')->insert([
            ['id' => 5, 'school_id' => 1, 'status_id' => 2],
            ['id' => 12, 'school_id' => 4, 'status_id' => 1],
            ['id' => 20, 'school_id' => 4, 'status_id' => 2],
        ]);
        DB::table('departments')->insert([
            ['id' => 7, 'school_id' => 4, 'academic_year_id' => 12],
            ['id' => 8, 'school_id' => 1, 'academic_year_id' => 5],
        ]);
        DB::table('schools')->insert(['id' => 4]);
        DB::table('roles')->insert(['id' => 1, 'name' => 'teacher']);
        DB::table('users')->insert(['id' => 1, 'role_id' => 1]);
        DB::table('staffs')->insert(['id' => 1, 'user_id' => 1, 'leave_request_balance' => 5, 'remaining_leave_request_balance' => 3]);
        DB::table('school_staff')->insert(['school_id' => 4, 'staff_id' => 1]);
        DB::table('settings')->insert(['school_id' => 4, 'key' => 'leave_request_balance', 'value' => '10']);
    }

    private function activate(int $yearId)
    {
        $user = new User;
        $user->setRelation('role', new Role(['type' => 'student']));
        $user->setRelation('student', new Student(['school_id' => 4, 'department_id' => 7]));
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

    public function test_activation_updates_only_target_school_and_repeat_does_not_add_leave_twice(): void
    {
        $this->assertSame(200, $this->activate(20)->getStatusCode());
        $this->assertEquals(20, DB::table('departments')->where('id', 7)->value('academic_year_id'));
        $this->assertEquals(5, DB::table('departments')->where('id', 8)->value('academic_year_id'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(13, DB::table('staffs')->where('id', 1)->value('remaining_leave_request_balance'));
        $this->assertSame(200, $this->activate(20)->getStatusCode());
        $this->assertEquals(13, DB::table('staffs')->where('id', 1)->value('remaining_leave_request_balance'));
    }

    public function test_later_failure_rolls_back_activation_and_department_changes(): void
    {
        DB::statement('DROP TABLE settings');
        try {
            $this->activate(20);
            $this->fail('Expected the missing settings table to abort activation.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('settings', $exception->getMessage());
        }
        $this->assertEquals(12, DB::table('departments')->where('id', 7)->value('academic_year_id'));
        $this->assertEquals(1, DB::table('academic_years')->where('id', 12)->value('status_id'));
        $this->assertEquals(2, DB::table('academic_years')->where('id', 20)->value('status_id'));
    }
}
