<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\StudentController;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentFeeTransaction;
use App\Models\User;
use App\Services\AcademicYearTuitionService;
use App\Services\ActionLogService;
use App\Services\StudentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentProfileFeeSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone_number TEXT, role_id INTEGER, password TEXT, plain_password TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'roles (id INTEGER PRIMARY KEY, name TEXT, type TEXT, deleted_at TEXT)',
            'students (id INTEGER PRIMARY KEY, user_id INTEGER, full_name TEXT, school_id INTEGER, department_id INTEGER, current_school_class_id INTEGER, current_section_id INTEGER, birth_date TEXT, gender TEXT, admission_date TEXT, status_id INTEGER, is_zindany_syase INTEGER, is_shahidana INTEGER, has_clothing INTEGER, has_student_identity INTEGER, has_first_semester_food INTEGER, has_second_semester_food INTEGER, has_book INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, deleted_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'school_staff (staff_id INTEGER, school_id INTEGER)',
            'department_staff (staff_id INTEGER, department_id INTEGER)',
            'departments (id INTEGER PRIMARY KEY, school_id INTEGER, academic_year_id INTEGER, deleted_at TEXT)',
            'school_classes (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'sections (id INTEGER PRIMARY KEY, deleted_at TEXT)',
            'statuses (id INTEGER PRIMARY KEY)',
            'attachments (id INTEGER PRIMARY KEY, attachable_id INTEGER, attachable_type TEXT, file_path TEXT, deleted_at TEXT)',
            'academic_contexts (id INTEGER PRIMARY KEY, school_id INTEGER, department_id INTEGER, academic_year_id INTEGER, school_class_id INTEGER, section_id INTEGER, subject_id INTEGER, semester_id INTEGER, created_at TEXT, updated_at TEXT)',
            'department_school_class_prices (id INTEGER PRIMARY KEY, department_id INTEGER, school_class_id INTEGER, price NUMERIC)',
            'settings (id INTEGER PRIMARY KEY, school_id INTEGER, key TEXT, value TEXT, deleted_at TEXT)',
            'discounts (id INTEGER PRIMARY KEY, academic_context_id INTEGER, deleted_at TEXT)',
            'student_fee_transactions (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, fee_type_id INTEGER, date TEXT, note TEXT, debt_amount NUMERIC, credit_amount NUMERIC, added_by INTEGER, discount_id INTEGER, government_discount_percentage NUMERIC, zindany_syase_discount_percentage NUMERIC, shahidana_discount_percentage NUMERIC, personal_discount_amount NUMERIC, deleted_at TEXT, created_at TEXT, updated_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('roles')->insert([['id' => 1, 'name' => 'admin', 'type' => 'staff'], ['id' => 2, 'name' => 'student', 'type' => 'student']]);
        DB::table('users')->insert([['id' => 1, 'name' => 'Admin', 'role_id' => 1], ['id' => 2, 'name' => 'Student', 'role_id' => 2]]);
        DB::table('staffs')->insert(['id' => 1, 'user_id' => 1]);
        DB::table('schools')->insert(['id' => 4]);
        DB::table('school_staff')->insert(['staff_id' => 1, 'school_id' => 4]);
        DB::table('department_staff')->insert(['staff_id' => 1, 'department_id' => 7]);
        DB::table('departments')->insert(['id' => 7, 'school_id' => 4, 'academic_year_id' => 11]);
        DB::table('school_classes')->insert([['id' => 19], ['id' => 20]]);
        DB::table('sections')->insert([['id' => 19], ['id' => 20]]);
        DB::table('statuses')->insert(['id' => 1]);
        DB::table('students')->insert([
            'id' => 100, 'user_id' => 2, 'full_name' => '{"ckb":"Student","en":"Student","ar":"Student"}',
            'school_id' => 4, 'department_id' => 7, 'current_school_class_id' => 19, 'current_section_id' => 19,
            'birth_date' => '2015-01-01', 'gender' => 'male', 'admission_date' => '2025-09-01', 'status_id' => 1,
            'is_zindany_syase' => 0, 'is_shahidana' => 0, 'has_clothing' => 0, 'has_student_identity' => 0,
            'has_first_semester_food' => 0, 'has_second_semester_food' => 0, 'has_book' => 0,
        ]);
        DB::table('academic_contexts')->insert(['id' => 1, 'school_id' => 4, 'department_id' => 7, 'academic_year_id' => 11, 'school_class_id' => 19, 'section_id' => 19, 'subject_id' => 40, 'semester_id' => 50]);
        DB::table('department_school_class_prices')->insert(['department_id' => 7, 'school_class_id' => 19, 'price' => 1500000]);
        $year = new AcademicYear;
        $year->id = 11;
        DB::transaction(fn () => (new AcademicYearTuitionService)->createDebt(Student::findOrFail(100), $year, 1));
    }

    private function updateProfile(array $overrides = [], bool $expectLog = true)
    {
        $data = array_replace([
            'name' => 'Edited student', 'role_id' => 2, 'full_name' => ['ckb' => 'Edited student', 'en' => 'Student', 'ar' => 'Student'],
            'school_id' => 4, 'department_id' => 7, 'current_school_class_id' => 19, 'current_section_id' => 19,
            'birth_date' => '2015-01-01', 'gender' => 'male', 'admission_date' => '2025-09-01', 'status_id' => 1,
            'is_zindany_syase' => false, 'is_shahidana' => false, 'has_clothing' => false, 'has_student_identity' => false,
            'has_first_semester_food' => false, 'has_second_semester_food' => false, 'has_book' => false,
        ], $overrides);
        $request = Request::create('/api/students/100', 'POST', $data);
        $request->setUserResolver(fn () => User::findOrFail(1));
        $logger = $this->createMock(ActionLogService::class);
        $logger->expects($expectLog ? $this->once() : $this->never())->method('log');

        return (new StudentController(new StudentService, $logger))->update($request, 100);
    }

    public function test_unrelated_profile_edit_preserves_rollover_tuition_even_without_class_price(): void
    {
        DB::table('department_school_class_prices')->delete();
        $fee = StudentFeeTransaction::first()->toArray();
        $response = $this->updateProfile();
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(1, StudentFeeTransaction::count());
        $this->assertEquals($fee, StudentFeeTransaction::first()->toArray());
        $this->assertEquals('Edited student', User::findOrFail(2)->name);
    }

    public function test_enabling_book_fee_does_not_duplicate_or_reprice_annual_tuition(): void
    {
        DB::table('settings')->insert(['school_id' => 4, 'key' => 'book_fee', 'value' => '10000']);
        $tuition = StudentFeeTransaction::first();
        $tuition->update(['government_discount_percentage' => 10]);
        $response = $this->updateProfile(['has_book' => true]);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(1, StudentFeeTransaction::where('fee_type_id', 5)->count());
        $this->assertEquals(2000000, $tuition->fresh()->debt_amount);
        $this->assertEquals(10, $tuition->fresh()->government_discount_percentage);
        $this->assertEquals(10000, StudentFeeTransaction::where('fee_type_id', 4)->sole()->debt_amount);
    }

    public function test_class_change_reuses_current_year_fee_and_preserves_previous_year_record(): void
    {
        DB::table('academic_contexts')->insert(['id' => 10, 'school_id' => 4, 'department_id' => 7, 'academic_year_id' => 10, 'school_class_id' => 19]);
        $old = StudentFeeTransaction::create(['student_id' => 100, 'academic_context_id' => 10, 'fee_type_id' => 5, 'date' => now(), 'debt_amount' => 1700000, 'credit_amount' => 0, 'added_by' => 1]);
        $oldData = $old->fresh()->toArray();
        DB::table('academic_contexts')->insert(['id' => 11, 'school_id' => 4, 'department_id' => 7, 'academic_year_id' => 11, 'school_class_id' => 20, 'section_id' => 20, 'subject_id' => 41, 'semester_id' => 50]);
        $response = $this->updateProfile(['current_school_class_id' => 20, 'current_section_id' => 20]);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(2, StudentFeeTransaction::count());
        $this->assertEquals($oldData, $old->fresh()->toArray());
        $current = (new AcademicYearTuitionService)->findFeeForYear(Student::findOrFail(100), 11, 5);
        $this->assertEquals(2000000, $current->debt_amount);
        $this->assertEquals(20, $current->academicContext->school_class_id);
    }

    public function test_fee_setup_failure_rolls_back_profile_and_user_edits(): void
    {
        DB::table('student_fee_transactions')->delete();
        DB::table('department_school_class_prices')->delete();
        $response = $this->updateProfile(['has_book' => true], false);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertEquals('Student', User::findOrFail(2)->name);
        $this->assertEquals(0, Student::findOrFail(100)->has_book);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, StudentFeeTransaction::count());
    }

    private function prepareLockedYearPayment(): void
    {
        DB::statement('CREATE TABLE academic_years (id INTEGER PRIMARY KEY, school_id INTEGER, title TEXT, start_date TEXT, end_date TEXT, status_id INTEGER, is_locked BOOLEAN DEFAULT FALSE, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE fee_types (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE semesters (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)');
        foreach (['school_classes', 'sections', 'departments'] as $table) {
            DB::statement('ALTER TABLE '.$table.' ADD COLUMN name TEXT');
        }
        DB::statement('ALTER TABLE discounts ADD COLUMN title TEXT');
        DB::table('academic_years')->insert([
            ['id' => 10, 'school_id' => 4, 'title' => 'Old', 'status_id' => 2],
            ['id' => 11, 'school_id' => 4, 'title' => 'Current', 'status_id' => 1],
        ]);
        DB::table('fee_types')->insert(['id' => 5]);
        DB::table('academic_contexts')->insert(['id' => 100, 'school_id' => 4, 'department_id' => 7, 'academic_year_id' => 10, 'school_class_id' => 19, 'section_id' => 19]);
        DB::table('student_fee_transactions')->insert(['student_id' => 100, 'academic_context_id' => 100, 'fee_type_id' => 5, 'debt_amount' => 2000000, 'credit_amount' => 0]);
        \App\Database\AcademicYearLocks::install();
        DB::table('academic_years')->where('id', 10)->update(['is_locked' => true]);
    }

    private function payPreviousYear(array $overrides = [])
    {
        $request = Request::create('/api/student-fee-transactions', 'POST', array_replace([
            'student_id' => 100, 'academic_year_id' => 10, 'fee_type_id' => 5,
            'debt_amount' => 0, 'credit_amount' => 500000, 'date' => '2026-11-16',
        ], $overrides));
        $request->setUserResolver(fn () => User::findOrFail(1));

        return (new \App\Http\Controllers\Api\StudentFeeTransactionController)->store($request);
    }

    public function test_payment_api_can_pay_locked_previous_year_without_changing_original_charge(): void
    {
        $this->prepareLockedYearPayment();
        // A previous-year payment does not require a current-year subject/section context.
        DB::table('academic_contexts')->where('id', 1)->update(['section_id' => null]);
        $response = $this->payPreviousYear();
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertEquals(500000, StudentFeeTransaction::where('academic_context_id', 100)->sum('credit_amount'));
        $this->assertEquals(2000000, StudentFeeTransaction::where('academic_context_id', 100)->sum('debt_amount'));
        $this->assertSame(1, StudentFeeTransaction::whereHas('academicContext', fn ($q) => $q->where('academic_year_id', 11))->count());
    }

    public function test_student_profile_edit_still_works_when_previous_year_is_locked(): void
    {
        $this->prepareLockedYearPayment();
        $response = $this->updateProfile();
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertEquals(2000000, StudentFeeTransaction::where('academic_context_id', 100)->sum('debt_amount'));
    }

    public function test_payment_api_rejects_historical_new_charges_and_discounts(): void
    {
        $this->prepareLockedYearPayment();
        $this->assertSame(422, $this->payPreviousYear(['credit_amount' => 0, 'debt_amount' => 100])->getStatusCode());
        $this->assertSame(422, $this->payPreviousYear(['personal_discount_amount' => 10])->getStatusCode());
        $this->assertSame(2, StudentFeeTransaction::count());
    }
}
