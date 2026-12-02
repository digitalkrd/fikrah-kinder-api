<?php

namespace Tests\Feature;

use App\Exports\StudentsExport;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\StudentFeeTransactionImportController;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Api\StaffSalaryTransactionController;
use App\Http\Controllers\Api\StudentImportController;
use App\Http\Middleware\SuperAdminMiddleware;
use App\Http\Middleware\TenantInputGuard;
use App\Models\StaffSalaryTransaction;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone_number TEXT, role_id INTEGER, code TEXT, password TEXT, plain_password TEXT, language_id INTEGER, remember_token TEXT, email_verified_at TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'roles (id INTEGER PRIMARY KEY, name TEXT, type TEXT, school_id INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, name TEXT, deleted_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, type TEXT, status_id INTEGER, deleted_at TEXT)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
            'department_staff (department_id INTEGER, staff_id INTEGER)',
            'students (id INTEGER PRIMARY KEY, user_id INTEGER, school_id INTEGER, department_id INTEGER, status_id INTEGER, student_code TEXT, deleted_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('schools')->insert([['id' => 1, 'name' => 'Customer A'], ['id' => 2, 'name' => 'Customer B']]);
        DB::table('departments')->insert([['id' => 10, 'school_id' => 1, 'name' => 'A dept'], ['id' => 20, 'school_id' => 2, 'name' => 'B dept']]);
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'type' => 'staff', 'school_id' => 1],
            ['id' => 2, 'name' => 'super_admin', 'type' => 'staff', 'school_id' => null],
            ['id' => 3, 'name' => 'student', 'type' => 'student', 'school_id' => 1],
            ['id' => 4, 'name' => 'student', 'type' => 'student', 'school_id' => 2],
        ]);
        // Staff admin of customer A only
        DB::table('users')->insert(['id' => 1, 'name' => 'Admin A', 'role_id' => 1]);
        DB::table('staffs')->insert(['id' => 1, 'user_id' => 1, 'type' => 'admin', 'status_id' => 1]);
        DB::table('school_staff')->insert(['school_id' => 1, 'staff_id' => 1]);
        DB::table('department_staff')->insert(['department_id' => 10, 'staff_id' => 1]);
        DB::table('students')->insert([
            ['id' => 100, 'school_id' => 1, 'department_id' => 10, 'status_id' => 1, 'student_code' => 'A-1'],
            ['id' => 200, 'school_id' => 2, 'department_id' => 20, 'status_id' => 1, 'student_code' => 'B-1'],
        ]);
    }

    private function callPrivate(object $object, string $method, array $args): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $args);
    }

    private function routeMiddleware(string $method, string $uri): array
    {
        $route = Route::getRoutes()->match(Request::create('/api/'.$uri, $method));

        return $route->gatherMiddleware();
    }

    public static function superAdminRoutes(): array
    {
        return [
            ['GET', 'schools'], ['POST', 'schools'], ['GET', 'schools/5'], ['POST', 'schools/5'], ['DELETE', 'schools/5'],
            ['GET', 'guardians'], ['POST', 'guardians'], ['DELETE', 'guardians/5'],
            ['GET', 'action-logs'], ['DELETE', 'action-logs/5'],
            ['POST', 'languages'], ['POST', 'languages/5'], ['DELETE', 'languages/5'],
            ['POST', 'religions'], ['POST', 'religions/5'], ['DELETE', 'religions/5'],
        ];
    }

    #[DataProvider('superAdminRoutes')]
    public function test_platform_wide_endpoints_require_super_admin(string $method, string $uri): void
    {
        $this->assertContains('super-admin', $this->routeMiddleware($method, $uri));
    }

    public static function permissionRoutes(): array
    {
        return [
            ['POST', 'shifts', 'hasPermission:edit setting'],
            ['DELETE', 'shifts/5', 'hasPermission:delete setting'],
            ['POST', 'expected-payment-percentages', 'hasPermission:add department class price'],
            ['POST', 'expected-payment-percentages/5', 'hasPermission:edit department class price'],
            ['DELETE', 'expected-payment-percentages/5', 'hasPermission:delete department class price'],
            ['POST', 'student-imports', 'hasPermission:add student'],
            ['POST', 'student-fee-transaction-imports', 'hasPermission:add student fee transaction'],
        ];
    }

    #[DataProvider('permissionRoutes')]
    public function test_school_endpoints_require_a_permission(string $method, string $uri, string $middleware): void
    {
        $this->assertContains($middleware, $this->routeMiddleware($method, $uri));
    }

    public function test_dropdown_lists_stay_available_to_logged_in_users(): void
    {
        foreach (['schools/list', 'languages/list', 'religions/list', 'shifts/list'] as $uri) {
            $middleware = $this->routeMiddleware('GET', $uri);
            $this->assertNotContains('super-admin', $middleware, $uri);
            $this->assertContains('auth:sanctum', $middleware, $uri);
        }
    }

    public function test_super_admin_middleware_only_lets_the_super_admin_role_through(): void
    {
        $middleware = new SuperAdminMiddleware;
        $next = fn () => response('ok');

        foreach ([1 => 403, 3 => 403, 2 => 200] as $roleId => $expected) {
            $user = new User;
            $user->setRelation('role', Role::find($roleId));
            $request = Request::create('/api/schools', 'POST');
            $request->setUserResolver(fn () => $user);
            $this->assertSame($expected, $middleware->handle($request, $next)->getStatusCode(), "role {$roleId}");
        }
    }

    public function test_school_admins_cannot_name_a_role_super_admin(): void
    {
        $rule = $this->callPrivate(new RoleController, 'reservedNameRule', []);
        foreach (['super_admin', ' Super_Admin '] as $name) {
            $this->assertTrue(Validator::make(['name' => $name], ['name' => [$rule]])->fails(), $name);
        }
        $this->assertFalse(Validator::make(['name' => 'admin assistant'], ['name' => [$rule]])->fails());
    }

    private function importRow(int $schoolId, int $departmentId, int $roleId): array
    {
        return ['role_id' => $roleId, 'student_data' => ['school_id' => $schoolId, 'department_id' => $departmentId]];
    }

    public function test_student_import_accepts_own_school_department_and_student_role(): void
    {
        $controller = app(StudentImportController::class);
        $this->callPrivate($controller, 'assertRowIsAllowed', [$this->importRow(1, 10, 3), User::find(1)]);
        $this->addToAssertionCount(1);
    }

    public static function forbiddenImportRows(): array
    {
        return [
            'another customer school' => [2, 20, 4],
            'department of another school' => [1, 20, 3],
            'admin role' => [1, 10, 1],
            'super admin role' => [1, 10, 2],
            'student role of another school' => [1, 10, 4],
        ];
    }

    #[DataProvider('forbiddenImportRows')]
    public function test_student_import_rejects_rows_outside_the_importers_school(int $schoolId, int $departmentId, int $roleId): void
    {
        $this->expectException(\Exception::class);
        $controller = app(StudentImportController::class);
        $this->callPrivate($controller, 'assertRowIsAllowed', [$this->importRow($schoolId, $departmentId, $roleId), User::find(1)]);
    }

    public function test_fee_import_cannot_target_a_student_of_another_customer(): void
    {
        $controller = app(StudentFeeTransactionImportController::class);
        $headers = array_flip(['student_code', 'fee_type', 'transaction_type', 'amount']);

        $this->expectExceptionMessage('B-1');
        $this->callPrivate($controller, 'extractTransactionDataFromRow', [['B-1', 'Tuition', 'credit', 100], $headers, 1, 1, [1]]);
    }

    public function test_passwords_are_no_longer_stored_readable_or_exported(): void
    {
        $user = User::create(['name' => 'New', 'role_id' => 3, 'password' => 'secret123', 'plain_password' => 'secret123']);
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('plain_password'));
        $this->assertNotSame('secret123', DB::table('users')->where('id', $user->id)->value('password'));

        $student = Student::find(100);
        $student->setRelation('user', $user);
        $export = new StudentsExport([$student]);
        $this->assertNotContains('Password', $export->headings());
        $this->assertArrayNotHasKey('password', $export->collection()->first());
    }

    public function test_staff_without_schools_sees_nothing_instead_of_everything(): void
    {
        DB::table('users')->insert(['id' => 5, 'name' => 'Loose staff', 'role_id' => 1]);
        DB::table('staffs')->insert(['id' => 5, 'user_id' => 5, 'type' => 'teacher', 'status_id' => 1]);

        $this->assertSame([[UtilityHelper::NO_ACCESS], [UtilityHelper::NO_ACCESS]], UtilityHelper::staffScope(User::find(5)));
        $this->assertSame([UtilityHelper::NO_ACCESS], UtilityHelper::getUserSchoolIds(User::find(5)));
    }

    public function test_staff_without_departments_gets_their_own_schools_departments(): void
    {
        DB::table('users')->insert(['id' => 6, 'name' => 'School-level staff', 'role_id' => 1]);
        DB::table('staffs')->insert(['id' => 6, 'user_id' => 6, 'type' => 'accountant', 'status_id' => 1]);
        DB::table('school_staff')->insert(['school_id' => 1, 'staff_id' => 6]);
        // A department row of ANOTHER school must not leak in.
        DB::table('department_staff')->insert(['department_id' => 20, 'staff_id' => 6]);

        $this->assertSame([[10], [1]], UtilityHelper::staffScope(User::find(6)));
    }

    private function guard(array $input, int $userId = 1, string $method = 'POST'): int
    {
        $request = Request::create('/api/anything', $method, $input);
        $request->setUserResolver(fn () => User::find($userId));

        return (new TenantInputGuard)->handle($request, fn () => response('ok'))->getStatusCode();
    }

    public static function foreignInput(): array
    {
        return [
            'other school' => [['school_id' => 2]],
            'other school in a list' => [['school_ids' => [1, 2]]],
            'other department' => [['department_id' => 20]],
            'other student' => [['student_id' => 200]],
            'other student, nested' => [['students' => [['student_id' => 100], ['student_id' => 200]]]],
            'other school role' => [['role_id' => 4]],
            'super admin role' => [['role_id' => 2]],
            'unknown id' => [['department_id' => 999]],
            'other student in a query string' => [['student_ids' => ['200']]],
        ];
    }

    #[DataProvider('foreignInput')]
    public function test_requests_naming_another_schools_records_are_refused(array $input): void
    {
        $this->assertSame(403, $this->guard($input));
        $this->assertSame(403, $this->guard($input, 1, 'GET'));
    }

    public function test_requests_naming_own_records_pass(): void
    {
        $this->assertSame(200, $this->guard([
            'school_id' => 1, 'department_ids' => [10], 'role_id' => 3,
            'students' => [['student_id' => 100]], 'name' => 'x', 'student_code' => '200',
        ]));
        $this->assertSame(200, $this->guard(['department_id' => '', 'student_id' => null]));
    }

    public function test_the_platform_super_admin_is_not_limited_by_the_guard(): void
    {
        DB::table('users')->insert(['id' => 9, 'name' => 'Platform', 'role_id' => 2]);
        $this->assertSame(200, $this->guard(['school_id' => 2, 'role_id' => 2], 9));
    }

    public function test_tenant_guard_runs_on_every_authenticated_route(): void
    {
        foreach ([['POST', 'staffs'], ['POST', 'students'], ['GET', 'attendances/5'], ['POST', 'notifications/5']] as [$method, $uri]) {
            $this->assertContains('tenant-input', $this->routeMiddleware($method, $uri), $uri);
        }
        $this->assertContains('hasPermission:view attendance|view student attendance', $this->routeMiddleware('GET', 'attendances/5'));
    }

    public function test_salary_edits_replace_bonus_and_deduction_instead_of_stacking(): void
    {
        $row = new StaffSalaryTransaction(['total_salary' => 1_100_000, 'added_amount' => 150_000, 'subtracted_amount' => 50_000]);

        $this->assertSame(1_000_000.0, StaffSalaryTransactionController::salaryBeforeAdjustments($row));
    }

    public function test_migration_clears_existing_plain_passwords(): void
    {
        DB::table('users')->insert(['id' => 50, 'name' => 'Old', 'password' => 'hash', 'plain_password' => '12345678']);
        $migration = require database_path('migrations/2026_12_02_000000_clear_plain_passwords_from_users_table.php');
        $migration->up();
        $this->assertNull(DB::table('users')->where('id', 50)->value('plain_password'));
        $this->assertSame('hash', DB::table('users')->where('id', 50)->value('password'));
    }
}
