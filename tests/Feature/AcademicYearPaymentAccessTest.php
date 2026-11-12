<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AuthController;
use App\Http\Middleware\StudentAndStaffMiddleware;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AcademicYearPaymentAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-12 12:00:00');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, code TEXT, phone_number TEXT, password TEXT, role_id INTEGER, language_id INTEGER, deleted_at TEXT)',
            'roles (id INTEGER PRIMARY KEY, name TEXT, type TEXT, deleted_at TEXT)',
            'languages (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'students (id INTEGER PRIMARY KEY, user_id INTEGER, school_id INTEGER, department_id INTEGER, status_id INTEGER, has_expected_payment_percentage INTEGER, deleted_at TEXT)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, deleted_at TEXT)',
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, status_id INTEGER, start_date TEXT, end_date TEXT, deleted_at TEXT)',
            'expected_payment_percentages (id INTEGER PRIMARY KEY, school_id INTEGER, date TEXT, percentage NUMERIC, deleted_at TEXT)',
            'personal_access_tokens (id INTEGER PRIMARY KEY, tokenable_id INTEGER, tokenable_type TEXT, name TEXT, token TEXT, abilities TEXT, last_used_at TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('roles')->insert(['id' => 1, 'name' => 'student', 'type' => 'student']);
        DB::table('users')->insert(['id' => 1, 'email' => 'student@example.test', 'password' => Hash::make('test-password'), 'role_id' => 1]);
        DB::table('students')->insert(['id' => 1, 'user_id' => 1, 'school_id' => 4, 'department_id' => 7, 'status_id' => 1, 'has_expected_payment_percentage' => 1]);
        DB::table('departments')->insert(['id' => 7, 'school_id' => 4, 'academic_year_id' => 11]);
        DB::table('academic_years')->insert([
            ['id' => 10, 'school_id' => 4, 'status_id' => 2, 'start_date' => '2025-09-01', 'end_date' => '2026-06-30'],
            ['id' => 11, 'school_id' => 4, 'status_id' => 1, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30'],
        ]);
        DB::table('expected_payment_percentages')->insert(['school_id' => 4, 'date' => '2026-06-01', 'percentage' => 100]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function responses(int $paid): array
    {
        $service = $this->getMockBuilder(StudentService::class)->onlyMethods(['getDebtAndCreditBalance'])->getMock();
        $service->method('getDebtAndCreditBalance')->willReturn(['debt_after_all_discounts' => 2000000, 'total_credit' => $paid]);
        $login = Request::create('/api/login', 'POST', ['email' => 'student@example.test', 'password' => 'test-password']);
        $request = Request::create('/api/me', 'GET');
        $request->setUserResolver(fn () => User::findOrFail(1));

        return [
            (new AuthController)->login($login, $service),
            (new StudentAndStaffMiddleware($service))->handle($request, fn () => response()->json(['ok' => true])),
        ];
    }

    public function test_previous_year_rule_does_not_block_new_year_login_or_existing_session(): void
    {
        foreach ($this->responses(0) as $response) {
            $this->assertSame(200, $response->getStatusCode());
        }
        $this->assertNull((new StudentService)->getExpectedPaymentPercentage(Student::findOrFail(1)));
    }

    public function test_new_year_due_rule_is_enforced_consistently(): void
    {
        DB::table('expected_payment_percentages')->insert(['school_id' => 4, 'date' => '2026-11-01', 'percentage' => 25]);
        foreach ($this->responses(0) as $response) {
            $this->assertSame(401, $response->getStatusCode());
            $this->assertEquals(25, $response->getData(true)['data']['expected_percentage']);
        }
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_payment_at_required_percentage_allows_access(): void
    {
        DB::table('expected_payment_percentages')->insert(['school_id' => 4, 'date' => '2026-11-01', 'percentage' => 25]);
        foreach ($this->responses(500000) as $response) {
            $this->assertSame(200, $response->getStatusCode());
        }
    }

    public function test_future_and_other_school_rules_do_not_override_current_due_rule(): void
    {
        DB::table('expected_payment_percentages')->insert([
            ['school_id' => 4, 'date' => '2026-11-01', 'percentage' => 25],
            ['school_id' => 4, 'date' => '2026-12-01', 'percentage' => 100],
            ['school_id' => 1, 'date' => '2026-11-10', 'percentage' => 100],
        ]);
        $this->assertEquals(25, (new StudentService)->getExpectedPaymentPercentage(Student::findOrFail(1)));
    }

    public function test_rules_after_year_end_and_soft_deleted_rules_are_ignored(): void
    {
        Carbon::setTestNow('2027-08-01 12:00:00');
        DB::table('expected_payment_percentages')->insert([
            ['school_id' => 4, 'date' => '2026-11-01', 'percentage' => 25, 'deleted_at' => null],
            ['school_id' => 4, 'date' => '2027-07-01', 'percentage' => 100, 'deleted_at' => null],
            ['school_id' => 4, 'date' => '2027-06-01', 'percentage' => 100, 'deleted_at' => '2027-06-02'],
        ]);
        $this->assertEquals(25, (new StudentService)->getExpectedPaymentPercentage(Student::findOrFail(1)));
    }
}
