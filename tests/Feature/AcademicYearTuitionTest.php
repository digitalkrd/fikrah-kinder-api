<?php

namespace Tests\Feature;

use App\Models\AcademicContext;
use App\Models\AcademicYear;
use App\Models\DepartmentSchoolClassPrice;
use App\Models\Student;
use App\Models\StudentClassSubject;
use App\Models\StudentFeeTransaction;
use App\Services\AcademicYearStudentService;
use App\Services\AcademicYearTuitionService;
use App\Services\StudentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AcademicYearTuitionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // Isolated schema: never connect to the application's configured database.
        DB::statement('CREATE TABLE students (id INTEGER PRIMARY KEY, school_id INTEGER, department_id INTEGER, current_school_class_id INTEGER, current_section_id INTEGER, status_id INTEGER DEFAULT 1, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE subjects (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE sections (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::table('subjects')->insert(array_map(fn ($id) => ['id' => $id], [10, 30, 40, 50, 90, 99]));
        DB::table('sections')->insert(array_map(fn ($id) => ['id' => $id], [1, 2, 7, 99]));
        DB::statement('CREATE TABLE schools (id INTEGER PRIMARY KEY, academic_kind INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE school_classes (id INTEGER PRIMARY KEY, school_id INTEGER, department_id INTEGER, sort INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE student_class_subjects (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, added_by INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE department_school_class_prices (id INTEGER PRIMARY KEY, department_id INTEGER, school_class_id INTEGER, price NUMERIC, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE academic_contexts (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, department_id INTEGER, school_class_id INTEGER, semester_id INTEGER, section_id INTEGER, subject_id INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE student_fee_transactions (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, fee_type_id INTEGER, date TEXT, note TEXT, debt_amount NUMERIC, credit_amount NUMERIC, added_by INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::table('students')->insert(['id' => 1, 'school_id' => 1, 'department_id' => 2, 'current_school_class_id' => 3]);
    }

    public function test_creates_new_class_debt_once_and_preserves_previous_year_finances(): void
    {
        DepartmentSchoolClassPrice::create(['department_id' => 2, 'school_class_id' => 2, 'price' => 100]);
        DepartmentSchoolClassPrice::create(['department_id' => 2, 'school_class_id' => 3, 'price' => 200]);
        $oldContext = AcademicContext::create(['school_id' => 1, 'department_id' => 2, 'academic_year_id' => 4, 'school_class_id' => 2]);
        $oldFee = StudentFeeTransaction::create(['student_id' => 1, 'academic_context_id' => $oldContext->id, 'fee_type_id' => 5, 'debt_amount' => 100, 'credit_amount' => 50, 'date' => now(), 'added_by' => 9]);
        $year = new AcademicYear;
        $year->id = 5;
        $service = new AcademicYearTuitionService;

        DB::transaction(function () use ($service, $year) {
            $service->createDebt(Student::findOrFail(1), $year, 9);
            $service->createDebt(Student::findOrFail(1), $year, 9);
        });

        $this->assertSame(2, StudentFeeTransaction::count());
        $newFee = StudentFeeTransaction::latest('id')->first();
        $this->assertEquals(2000000, $newFee->debt_amount);
        $this->assertEquals(0, $newFee->credit_amount);
        $this->assertEquals(9, $newFee->added_by);
        $this->assertEquals(5, $newFee->academicContext->academic_year_id);
        $this->assertEquals(3, $newFee->academicContext->school_class_id);
        $this->assertEquals(50, $oldFee->fresh()->credit_amount);
    }

    public function test_creates_fixed_debt_without_any_class_price(): void
    {
        $year = new AcademicYear;
        $year->id = 5;
        DB::transaction(fn () => (new AcademicYearTuitionService)->createDebt(Student::findOrFail(1), $year, 9));
        $this->assertEquals(2000000, StudentFeeTransaction::first()->debt_amount);
        $this->assertSame(1, AcademicContext::count());
    }

    private function setupRollover(?float $mark): array
    {
        DB::table('school_classes')->insert([
            ['id' => 3, 'school_id' => 1, 'department_id' => 2, 'sort' => 2],
            ['id' => 4, 'school_id' => 1, 'department_id' => 2, 'sort' => 3],
            ['id' => 5, 'school_id' => 1, 'department_id' => 99, 'sort' => 3],
        ]);
        $old = AcademicContext::create(['school_id' => 1, 'department_id' => 2, 'academic_year_id' => 4, 'school_class_id' => 3, 'section_id' => 2, 'subject_id' => 10]);
        StudentClassSubject::create(['student_id' => 1, 'academic_context_id' => $old->id, 'added_by' => 9]);
        foreach ([3, 4] as $classId) {
            AcademicContext::create(['school_id' => 1, 'department_id' => 2, 'academic_year_id' => 5, 'school_class_id' => $classId, 'section_id' => 1, 'subject_id' => $classId * 10]);
        }
        // Another department's section must never be chosen.
        AcademicContext::create(['school_id' => 1, 'department_id' => 99, 'academic_year_id' => 5, 'school_class_id' => 4, 'section_id' => 99, 'subject_id' => 99]);
        $results = $this->createMock(StudentService::class);
        $results->method('calculateStudentSubjectsMark')->willReturnCallback(function ($studentId, $filters) use ($mark) {
            $this->assertEquals(4, $filters['academic_year_id']);

            return ['subjects' => $mark === null ? [] : [['subject_id' => 10, 'student_total_mark' => $mark]]];
        });
        $previous = new AcademicYear;
        $previous->id = 4;
        $new = new AcademicYear;
        $new->id = 5;

        return [new AcademicYearStudentService($results, new AcademicYearTuitionService), $previous, $new];
    }

    public function test_pass_at_fifty_promotes_assigns_new_subjects_and_charges_once_on_retry(): void
    {
        [$service, $previous, $new] = $this->setupRollover(50);
        DB::transaction(function () use ($service, $previous, $new) {
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
        });
        $student = Student::findOrFail(1);
        $this->assertEquals(4, $student->current_school_class_id);
        $this->assertEquals(1, $student->current_section_id);
        $this->assertSame(2, StudentClassSubject::count());
        $this->assertEquals(40, StudentClassSubject::latest('id')->first()->academicContext->subject_id);
        $this->assertSame(1, StudentFeeTransaction::count());
        $this->assertEquals(2000000, StudentFeeTransaction::first()->debt_amount);
    }

    public function test_failed_student_stays_in_class_and_receives_new_year_subjects_and_debt(): void
    {
        [$service, $previous, $new] = $this->setupRollover(49);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(30, StudentClassSubject::latest('id')->first()->academicContext->subject_id);
        $this->assertEquals(2000000, StudentFeeTransaction::first()->debt_amount);
    }

    public function test_later_student_failure_rolls_back_earlier_student_assignments_and_debt(): void
    {
        [$service, $previous, $new] = $this->setupRollover(50);
        DB::table('students')->insert(['id' => 2, 'school_id' => 1, 'department_id' => 99, 'current_school_class_id' => 5]);
        try {
            DB::transaction(function () use ($service, $previous, $new) {
                $service->enroll(Student::findOrFail(1), $previous, $new, 9);
                $service->enroll(Student::findOrFail(2), $previous, $new, 9);
            });
            $this->fail('Expected missing section subjects to abort the rollover.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subjects', $exception->errors());
        }
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertSame(1, StudentClassSubject::count());
        $this->assertSame(0, StudentFeeTransaction::count());
    }

    public function test_no_results_do_not_promote_student(): void
    {
        [$service, $previous, $new] = $this->setupRollover(null);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(2000000, StudentFeeTransaction::first()->debt_amount);
    }

    public function test_passing_mark_is_configurable(): void
    {
        config(['academic_year.passing_mark' => 60]);
        [$service, $previous, $new] = $this->setupRollover(59);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
    }

    public function test_explicit_route_moves_department_and_uses_destination_subjects_and_fee_context(): void
    {
        [$service, $previous, $new] = $this->setupRollover(50);
        config(['academic_year.schools.1.promotion_overrides' => [3 => 5]]);
        AcademicContext::create(['school_id' => 1, 'department_id' => 99, 'academic_year_id' => 5, 'school_class_id' => 5, 'section_id' => 7, 'subject_id' => 90]);
        DB::transaction(function () use ($service, $previous, $new) {
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
        });
        $student = Student::findOrFail(1);
        $this->assertEquals(5, $student->current_school_class_id);
        $this->assertEquals(99, $student->department_id);
        $this->assertEquals(7, $student->current_section_id);
        $this->assertEquals(90, StudentClassSubject::latest('id')->first()->academicContext->subject_id);
        $fee = StudentFeeTransaction::first();
        $this->assertEquals(99, $fee->academicContext->department_id);
        $this->assertEquals(5, $fee->academicContext->school_class_id);
        $this->assertSame(1, StudentFeeTransaction::count());
    }

    public function test_subjectless_kindergarten_promotes_enrolls_and_charges_once(): void
    {
        [$service, $previous, $new] = $this->setupRollover(null);
        config(['academic_year.schools.1' => [
            'kindergarten_class_ids' => [3, 4],
            'auto_promote_kindergarten' => true,
        ]]);
        AcademicContext::where('school_class_id', 4)->where('department_id', 2)->update(['subject_id' => null]);
        DB::transaction(function () use ($service, $previous, $new) {
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
        });
        $this->assertEquals(4, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(1, Student::findOrFail(1)->current_section_id);
        $this->assertNull(StudentClassSubject::latest('id')->first()->academicContext->subject_id);
        $this->assertSame(2, StudentClassSubject::count());
        $this->assertSame(1, StudentFeeTransaction::count());
        $this->assertEquals(2000000, StudentFeeTransaction::first()->debt_amount);
    }

    public function test_kindergarten_route_to_primary_gets_primary_subjects_without_marks(): void
    {
        [$service, $previous, $new] = $this->setupRollover(null);
        config(['academic_year.schools.1' => [
            'kindergarten_class_ids' => [3],
            'auto_promote_kindergarten' => true,
            'promotion_overrides' => [3 => 5],
        ]]);
        AcademicContext::create(['school_id' => 1, 'department_id' => 99, 'academic_year_id' => 5, 'school_class_id' => 5, 'section_id' => 7, 'subject_id' => 90]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(5, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(99, Student::findOrFail(1)->department_id);
        $this->assertEquals(90, StudentClassSubject::latest('id')->first()->academicContext->subject_id);
    }

    public function test_failed_student_does_not_follow_explicit_promotion_route(): void
    {
        [$service, $previous, $new] = $this->setupRollover(49);
        config(['academic_year.schools.1.promotion_overrides' => [3 => 5]]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(2, Student::findOrFail(1)->department_id);
    }

    public function test_school_eleven_uses_destination_price_once_and_preserves_it_on_retry(): void
    {
        DB::table('students')->where('id', 1)->update(['school_id' => 11]);
        DepartmentSchoolClassPrice::create(['department_id' => 2, 'school_class_id' => 2, 'price' => 1000000]);
        DepartmentSchoolClassPrice::create(['department_id' => 2, 'school_class_id' => 3, 'price' => 1500000]);
        $year = new AcademicYear;
        $year->id = 13;
        $service = new AcademicYearTuitionService;
        DB::transaction(fn () => $service->createDebt(Student::findOrFail(1), $year, 9));
        DepartmentSchoolClassPrice::where('school_class_id', 3)->update(['price' => 1700000]);
        DB::transaction(fn () => $service->createDebt(Student::findOrFail(1), $year, 9));
        $this->assertSame(1, StudentFeeTransaction::count());
        $this->assertEquals(1500000, StudentFeeTransaction::first()->debt_amount);
        $this->assertEquals(3, StudentFeeTransaction::first()->academicContext->school_class_id);
    }

    public function test_school_eleven_missing_price_aborts_without_fallback_or_new_records(): void
    {
        DB::table('students')->where('id', 1)->update(['school_id' => 11]);
        $year = new AcademicYear;
        $year->id = 13;
        try {
            DB::transaction(fn () => (new AcademicYearTuitionService)->createDebt(Student::findOrFail(1), $year, 9));
            $this->fail('Expected a missing-price error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('price', $exception->errors());
        }
        $this->assertSame(0, StudentFeeTransaction::count());
        $this->assertSame(0, AcademicContext::count());
    }

    private function setupInstitute(?float $mark = 50): array
    {
        $scenario = $this->setupRollover($mark);
        DB::table('students')->update(['school_id' => 11]);
        DB::table('school_classes')->update(['school_id' => 11]);
        DB::table('academic_contexts')->update(['school_id' => 11]);
        DB::table('schools')->insert(['id' => 11, 'academic_kind' => 3]);
        DB::table('school_classes')->where('id', 3)->update(['sort' => 3]);
        DB::table('school_classes')->where('id', 4)->update(['sort' => 25]);
        DepartmentSchoolClassPrice::create(['department_id' => 2, 'school_class_id' => 3, 'price' => 1000000]);
        DepartmentSchoolClassPrice::create(['department_id' => 2, 'school_class_id' => 4, 'price' => 1500000]);

        return $scenario;
    }

    public function test_institute_promotes_to_next_higher_sort_and_charges_destination_price(): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(4, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(1500000, StudentFeeTransaction::first()->debt_amount);
        $this->assertEquals(40, StudentClassSubject::latest('id')->first()->academicContext->subject_id);
    }

    public function test_passing_final_stage_graduates_without_new_enrollment_or_fee_even_on_retry(): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        config(['academic_year.schools.11.final_class_ids' => [3]]);
        DB::transaction(function () use ($service, $previous, $new) {
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
            $service->enroll(Student::findOrFail(1), $previous, $new, 9);
        });
        $this->assertEquals(11, Student::findOrFail(1)->status_id);
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertSame(1, StudentClassSubject::count());
        $this->assertSame(0, StudentFeeTransaction::count());
    }

    public function test_failed_final_stage_repeats_with_new_subjects_and_class_price(): void
    {
        [$service, $previous, $new] = $this->setupInstitute(49);
        config(['academic_year.schools.11.final_class_ids' => [3]]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(1, Student::findOrFail(1)->status_id);
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertSame(2, StudentClassSubject::count());
        $this->assertEquals(1000000, StudentFeeTransaction::first()->debt_amount);
    }

    public function test_unresolved_branch_stops_rollover_instead_of_picking_a_branch(): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        config(['academic_year.schools.11.manual_promotion_class_ids' => [3]]);
        try {
            DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
            $this->fail('Expected branch selection to be required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('promotion', $exception->errors());
        }
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertSame(0, StudentFeeTransaction::count());
    }

    public static function instituteRoutes(): array
    {
        return [[62, 63], [63, 64], [76, 75]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('instituteRoutes')]
    public function test_institute_explicit_tracks_never_cross(int $source, int $destination): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        DB::table('school_classes')->where('id', 3)->update(['id' => $source]);
        DB::table('school_classes')->where('id', 4)->update(['id' => $destination]);
        DB::table('academic_contexts')->where('school_class_id', 3)->update(['school_class_id' => $source]);
        DB::table('academic_contexts')->where('school_class_id', 4)->update(['school_class_id' => $destination]);
        DB::table('department_school_class_prices')->where('school_class_id', 4)->update(['school_class_id' => $destination]);
        DB::table('students')->where('id', 1)->update(['current_school_class_id' => $source]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals($destination, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals($destination, StudentFeeTransaction::first()->academicContext->school_class_id);
        $this->assertEquals(1500000, StudentFeeTransaction::first()->debt_amount);
    }

    public function test_inactive_institute_student_has_no_new_enrollment_or_debt(): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        DB::table('students')->where('id', 1)->update(['status_id' => 2]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(3, Student::findOrFail(1)->current_school_class_id);
        $this->assertSame(1, StudentClassSubject::count());
        $this->assertSame(0, StudentFeeTransaction::count());
    }
    public function test_institute_does_not_assign_retired_destination_subjects(): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        DB::table('subjects')->where('id', 40)->update(['deleted_at' => '2026-01-01']);
        AcademicContext::create(['school_id' => 11, 'department_id' => 2, 'academic_year_id' => 5, 'school_class_id' => 4, 'section_id' => 1, 'subject_id' => 90]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(4, Student::findOrFail(1)->current_school_class_id);
        $this->assertEquals(90, StudentClassSubject::latest('id')->first()->academicContext->subject_id);
        $this->assertSame(2, StudentClassSubject::count());
    }

    public function test_retired_subject_is_not_required_for_institute_promotion(): void
    {
        [$service, $previous, $new] = $this->setupInstitute();
        DB::table('subjects')->insert(['id' => 999, 'deleted_at' => '2026-01-01']);
        $retired = AcademicContext::create(['school_id' => 11, 'department_id' => 2, 'academic_year_id' => 4, 'school_class_id' => 3, 'section_id' => 2, 'subject_id' => 999]);
        StudentClassSubject::create(['student_id' => 1, 'academic_context_id' => $retired->id, 'added_by' => 9]);
        DB::transaction(fn () => $service->enroll(Student::findOrFail(1), $previous, $new, 9));
        $this->assertEquals(4, Student::findOrFail(1)->current_school_class_id);
        $this->assertTrue(StudentClassSubject::where('academic_context_id', $retired->id)->exists());
    }

}
