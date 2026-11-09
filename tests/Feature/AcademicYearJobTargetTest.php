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
            'users (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, deleted_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
            'academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, title TEXT, sort INTEGER, status_id INTEGER, deleted_at TEXT)',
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
}
