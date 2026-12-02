<?php

namespace Tests\Feature;

use App\Database\AcademicYearLocks;
use App\Http\Controllers\Api\AcademicYearController;
use App\Http\Middleware\AcademicYearWriteTransaction;
use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicYearLockTest extends TestCase
{
    private ?string $testSchema = null;

    protected function setUp(): void
    {
        parent::setUp();
        if ($port = getenv('ACADEMIC_LOCK_TEST_PG_PORT')) {
            // Opt-in integration run against a disposable PostgreSQL instance only.
            $schema = 'year_lock_test_'.bin2hex(random_bytes(6));
            config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
                'driver' => 'pgsql', 'host' => '/tmp', 'port' => $port,
                'database' => 'postgres', 'username' => get_current_user(), 'password' => '',
                'charset' => 'utf8', 'prefix' => '', 'search_path' => $schema, 'sslmode' => 'prefer',
            ]]);
            DB::purge('pgsql');
            $this->testSchema = $schema;
            DB::statement('CREATE SCHEMA '.$schema);
            DB::statement('SET search_path TO '.$schema);
        } else {
            config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
            DB::purge('sqlite');
        }
        foreach ([
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, title TEXT, status_id INTEGER, is_locked BOOLEAN DEFAULT FALSE, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'academic_contexts (id INTEGER PRIMARY KEY, academic_year_id INTEGER)',
            'student_activities (id INTEGER PRIMARY KEY, activity_id INTEGER, mark INTEGER)',
            'assessment_details (id INTEGER PRIMARY KEY, student_assessment_id INTEGER, note TEXT)',
            'attachments (id INTEGER PRIMARY KEY, attachable_type TEXT, attachable_id INTEGER, file_path TEXT)',
            'student_fee_transactions (id INTEGER PRIMARY KEY, academic_context_id INTEGER, debt_amount NUMERIC DEFAULT 0, credit_amount NUMERIC DEFAULT 0, discount_id INTEGER, personal_discount_amount NUMERIC, government_discount_percentage NUMERIC, zindany_syase_discount_percentage NUMERIC, shahidana_discount_percentage NUMERIC)',
            'schools (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
            'department_staff (department_id INTEGER, staff_id INTEGER)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, deleted_at TEXT)',
            'action_logs (id INTEGER PRIMARY KEY, user_id INTEGER, added_by INTEGER, action TEXT, old_data TEXT, new_data TEXT, created_at TEXT, updated_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.(DB::getDriverName() === 'pgsql' ? str_replace('INTEGER PRIMARY KEY', 'BIGSERIAL PRIMARY KEY', $table) : $table));
        }
        foreach (AcademicYearLocks::targets() as $table => $_) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                DB::statement("CREATE TABLE {$table} (id INTEGER PRIMARY KEY, academic_context_id INTEGER, note TEXT, deleted_at TEXT)");
            }
        }
        DB::table('academic_years')->insert([
            ['id' => 12, 'school_id' => 4, 'title' => 'Old', 'status_id' => 2],
            ['id' => 14, 'school_id' => 4, 'title' => 'Current', 'status_id' => 1],
            ['id' => 15, 'school_id' => 4, 'title' => 'Future', 'status_id' => 2],
            ['id' => 20, 'school_id' => 9, 'title' => 'Other school', 'status_id' => 2],
        ]);
        DB::table('academic_contexts')->insert([
            ['id' => 1, 'academic_year_id' => 12], ['id' => 2, 'academic_year_id' => 14], ['id' => 3, 'academic_year_id' => 15],
        ]);
        foreach (['activities', 'student_assessments', 'homeworks'] as $table) {
            DB::table($table)->insert(['id' => 1, 'academic_context_id' => 1]);
        }
        DB::table('student_activities')->insert(['id' => 1, 'activity_id' => 1, 'mark' => 70]);
        DB::table('assessment_details')->insert(['id' => 1, 'student_assessment_id' => 1, 'note' => 'original']);
        DB::table('student_fee_transactions')->insert(['id' => 1, 'academic_context_id' => 1, 'debt_amount' => 2000000]);
        AcademicYearLocks::install();
        DB::table('academic_years')->where('id', 12)->update(['is_locked' => true]);
    }

    protected function tearDown(): void
    {
        if ($this->testSchema) {
            DB::statement('DROP SCHEMA '.$this->testSchema.' CASCADE');
        }
        parent::tearDown();
    }

    private function blocked(callable $write): void
    {
        try {
            $write();
            $this->fail('Expected a locked year to reject the write.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(AcademicYearLocks::MESSAGE, $exception->getMessage());
        }
    }

    public function test_all_context_records_reject_insert_update_delete_and_moving_out_of_a_locked_year(): void
    {
        foreach (AcademicYearLocks::targets() as $table => $expression) {
            if (! str_contains($expression, 'ROW.academic_context_id') || $table === 'student_fee_transactions') {
                continue;
            }
            $this->blocked(fn () => DB::table($table)->insert(['id' => 100, 'academic_context_id' => 1]));
            // Seed an unlocked row then lock that year, to test existing history.
            DB::table($table)->insert(['id' => 101, 'academic_context_id' => 3]);
            DB::table('academic_years')->where('id', 15)->update(['is_locked' => true]);
            $this->blocked(fn () => DB::table($table)->where('id', 101)->update(['note' => 'changed']));
            $this->blocked(fn () => DB::table($table)->where('id', 101)->update(['deleted_at' => '2026-11-16']));
            $this->blocked(fn () => DB::table($table)->where('id', 101)->update(['academic_context_id' => 2]));
            $this->blocked(fn () => DB::table($table)->where('id', 101)->delete());
            DB::table('academic_years')->where('id', 15)->update(['is_locked' => false]);
        }
    }

    public function test_marks_assessment_details_and_contexts_cannot_bypass_the_lock(): void
    {
        $this->blocked(fn () => DB::table('student_activities')->where('id', 1)->update(['mark' => 90]));
        $this->blocked(fn () => DB::table('student_activities')->insert(['id' => 2, 'activity_id' => 1, 'mark' => 99]));
        $this->blocked(fn () => DB::table('assessment_details')->where('id', 1)->delete());
        $this->blocked(fn () => DB::table('academic_contexts')->where('id', 1)->update(['academic_year_id' => 14]));
        $this->blocked(fn () => DB::table('academic_contexts')->insert(['id' => 4, 'academic_year_id' => 12]));
        $this->assertEquals(70, DB::table('student_activities')->value('mark'));
    }

    public function test_only_new_plain_payments_are_allowed_in_locked_finance(): void
    {
        DB::table('student_fee_transactions')->insert(['id' => 2, 'academic_context_id' => 1, 'debt_amount' => 0, 'credit_amount' => 500000]);
        $this->assertEquals(500000, DB::table('student_fee_transactions')->sum('credit_amount'));
        foreach ([['debt_amount' => 100], ['credit_amount' => 500, 'personal_discount_amount' => 10], ['credit_amount' => 500, 'discount_id' => 1]] as $values) {
            $this->blocked(fn () => DB::table('student_fee_transactions')->insert($values + ['id' => 3, 'academic_context_id' => 1]));
        }
        $this->blocked(fn () => DB::table('student_fee_transactions')->where('id', 1)->update(['debt_amount' => 1]));
        $this->blocked(fn () => DB::table('student_fee_transactions')->where('id', 2)->delete());
    }

    public function test_reads_unlocked_future_year_and_profile_records_are_unaffected(): void
    {
        $this->assertSame('Old', AcademicYear::findOrFail(12)->title);
        foreach ([2, 3] as $context) {
            DB::table('homeworks')->insert(['id' => 10 + $context, 'academic_context_id' => $context, 'note' => 'new']);
            DB::table('homeworks')->where('id', 10 + $context)->update(['note' => 'edited']);
            DB::table('homeworks')->where('id', 10 + $context)->delete();
        }
        DB::table('attachments')->insert(['id' => 1, 'attachable_type' => 'App\\Models\\Student', 'attachable_id' => 1]);
        $this->blocked(fn () => DB::table('attachments')->insert(['id' => 2, 'attachable_type' => 'App\\Models\\Homework', 'attachable_id' => 1]));
        $this->blocked(fn () => AcademicYear::findOrFail(12)->delete());
        $this->blocked(fn () => AcademicYear::findOrFail(12)->update(['title' => 'changed']));
        DB::table('academic_years')->where('id', 12)->update(['is_locked' => false]);
        DB::table('student_activities')->where('id', 1)->update(['mark' => 75]);
        $this->assertEquals(75, DB::table('student_activities')->value('mark'));
    }

    public function test_failed_batch_rolls_back_earlier_writes_and_returns_conflict(): void
    {
        $response = (new AcademicYearWriteTransaction)->handle(Request::create('/test', 'POST'), function () {
            DB::table('homeworks')->insert(['id' => 9, 'academic_context_id' => 2]);
            DB::table('student_activities')->where('id', 1)->update(['mark' => 99]);

            return response()->json([]);
        });
        $this->assertSame(409, $response->getStatusCode());
        $this->assertFalse(DB::table('homeworks')->where('id', 9)->exists());
        $this->assertSame(0, DB::transactionLevel());
    }

    private function lockRequest(string $role, int $yearId, bool $locked)
    {
        DB::table('schools')->insertOrIgnore(['id' => 4]);
        DB::table('school_staff')->insertOrIgnore(['school_id' => 4, 'staff_id' => 1]);
        $user = new User;
        $user->id = 3;
        $user->setRelation('role', new Role(['name' => $role, 'type' => 'staff']));
        $staff = new Staff;
        $staff->id = 1;
        $user->setRelation('staff', $staff);
        $request = Request::create('/test', 'POST', ['is_locked' => $locked]);
        $request->setUserResolver(fn () => $user);

        return (new AcademicYearController)->updateLock($request, (string) $yearId);
    }

    public function test_lock_management_is_admin_only_school_scoped_and_cannot_lock_active_year(): void
    {
        $this->assertSame(403, $this->lockRequest('teacher', 15, true)->getStatusCode());
        $this->assertSame(409, $this->lockRequest('admin', 14, true)->getStatusCode());
        $this->assertSame(200, $this->lockRequest('admin', 15, true)->getStatusCode());
        $this->assertTrue(AcademicYear::findOrFail(15)->is_locked);
        $this->assertSame(200, $this->lockRequest('admin', 15, false)->getStatusCode());
        $this->assertSame(2, DB::table('action_logs')->count());
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->lockRequest('admin', 20, true);
    }

    public function test_locked_homework_attachment_keeps_its_physical_file(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('homeworks/original.pdf', 'original content');
        $url = asset('storage').'/homeworks/original.pdf';
        DB::table('academic_years')->where('id', 12)->update(['is_locked' => false]);
        DB::table('attachments')->insert(['id' => 2, 'attachable_type' => 'App\\Models\\Homework', 'attachable_id' => 1, 'file_path' => $url]);
        DB::table('academic_years')->where('id', 12)->update(['is_locked' => true]);
        $this->blocked(fn () => \App\Helpers\FileUploadHelper::deleteAttachments($url));
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('homeworks/original.pdf');
        $this->assertTrue(DB::table('attachments')->where('id', 2)->exists());
    }

    public function test_http_pipeline_returns_conflict_and_rolls_back_the_batch(): void
    {
        \Illuminate\Support\Facades\Route::post('/test-year-lock', function () {
            DB::table('homeworks')->insert(['id' => 9, 'academic_context_id' => 2]);
            DB::table('student_activities')->where('id', 1)->update(['mark' => 99]);
        })->middleware(AcademicYearWriteTransaction::class);
        $this->postJson('/test-year-lock')->assertStatus(409)
            ->assertJsonPath('data.code', AcademicYearLocks::MESSAGE);
        $this->assertFalse(DB::table('homeworks')->where('id', 9)->exists());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_migration_defaults_to_unlocked_and_can_be_rolled_back(): void
    {
        AcademicYearLocks::uninstall();
        DB::getSchemaBuilder()->table('academic_years', fn ($table) => $table->dropColumn('is_locked'));
        $migration = require database_path('migrations/2026_11_16_000001_add_academic_year_locks.php');
        $migration->up();
        $this->assertFalse(AcademicYear::findOrFail(12)->is_locked);
        DB::table('academic_years')->where('id', 12)->update(['is_locked' => true]);
        $this->blocked(fn () => DB::table('student_activities')->where('id', 1)->delete());
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('academic_years', 'is_locked'));
    }

    public function test_uninstall_removes_guards(): void
    {
        AcademicYearLocks::uninstall();
        DB::table('student_activities')->where('id', 1)->update(['mark' => 90]);
        $this->assertEquals(90, DB::table('student_activities')->value('mark'));
    }
}
