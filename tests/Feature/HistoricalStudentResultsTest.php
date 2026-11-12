<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\StudentResultController;
use App\Services\StudentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HistoricalStudentResultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'students (id INTEGER PRIMARY KEY, full_name TEXT, school_id INTEGER, department_id INTEGER, current_school_class_id INTEGER, current_section_id INTEGER, deleted_at TEXT)',
            'school_classes (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'sections (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'schools (id INTEGER PRIMARY KEY, name TEXT, school_type_id INTEGER, deleted_at TEXT)',
            'departments (id INTEGER PRIMARY KEY, name TEXT, school_id INTEGER, academic_year_id INTEGER, deleted_at TEXT)',
            'academic_years (id INTEGER PRIMARY KEY, title TEXT, school_id INTEGER, status_id INTEGER, deleted_at TEXT)',
            'academic_contexts (id INTEGER PRIMARY KEY, school_id INTEGER, department_id INTEGER, academic_year_id INTEGER, school_class_id INTEGER, section_id INTEGER, semester_id INTEGER, subject_id INTEGER)',
            'student_class_subjects (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, deleted_at TEXT)',
            'subjects (id INTEGER PRIMARY KEY, name TEXT, credit INTEGER, deleted_at TEXT)',
            'activities (id INTEGER PRIMARY KEY, name TEXT, mark NUMERIC, is_hidden INTEGER, is_main_mark INTEGER, academic_context_id INTEGER, deleted_at TEXT)',
            'student_activities (id INTEGER PRIMARY KEY, student_id INTEGER, activity_id INTEGER, subject_id INTEGER, school_class_id INTEGER, mark NUMERIC, added_by INTEGER, deleted_at TEXT, updated_at TEXT)',
            'semesters (id INTEGER PRIMARY KEY, name TEXT, is_second_trial INTEGER, deleted_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('schools')->insert(['id' => 4, 'name' => 'School', 'school_type_id' => 2]);
        DB::table('academic_years')->insert([['id' => 10, 'school_id' => 4, 'status_id' => 2], ['id' => 11, 'school_id' => 4, 'status_id' => 1]]);
        foreach ([2, 3] as $id) {
            DB::table('school_classes')->insert(['id' => $id, 'name' => 'Class '.$id]);
            DB::table('sections')->insert(['id' => $id, 'name' => 'Section '.$id]);
            DB::table('departments')->insert(['id' => $id, 'school_id' => 4, 'name' => 'Department '.$id, 'academic_year_id' => $id === 2 ? 10 : 11]);
            DB::table('semesters')->insert(['id' => $id, 'name' => 'Semester '.$id, 'is_second_trial' => 0]);
        }
        DB::table('students')->insert(['id' => 1, 'full_name' => '{"ckb":"Ahmed"}', 'school_id' => 4, 'department_id' => 2, 'current_school_class_id' => 2, 'current_section_id' => 2]);
        DB::table('subjects')->insert([['id' => 100, 'name' => 'Old subject', 'credit' => 1], ['id' => 200, 'name' => 'New subject', 'credit' => 1]]);
        foreach ([1, 2, 3] as $id) {
            $old = $id !== 2;
            DB::table('academic_contexts')->insert(['id' => $id, 'school_id' => 4, 'department_id' => $old ? 2 : 3, 'academic_year_id' => $old ? 10 : 11, 'school_class_id' => $old ? 2 : 3, 'section_id' => $old ? 2 : 3, 'semester_id' => $old ? 2 : 3, 'subject_id' => $id === 1 ? 100 : 200]);
            if ($id !== 3) {
                DB::table('student_class_subjects')->insert(['student_id' => 1, 'academic_context_id' => $id]);
            }
            DB::table('activities')->insert(['id' => $id, 'name' => 'Exam', 'mark' => 100, 'is_hidden' => 0, 'is_main_mark' => 1, 'academic_context_id' => $id]);
            DB::table('student_activities')->insert(['student_id' => 1, 'activity_id' => $id, 'subject_id' => $id === 1 ? 100 : 200, 'school_class_id' => $old ? 2 : 3, 'mark' => [1 => 75, 2 => 25, 3 => 99][$id]]);
        }
    }

    private function promote(): void
    {
        DB::table('students')->where('id', 1)->update(['department_id' => 3, 'current_school_class_id' => 3, 'current_section_id' => 3]);
    }

    public function test_previous_year_results_stay_identical_after_class_department_and_section_change(): void
    {
        $service = new StudentService;
        $before = $service->calculateStudentSubjectsMark(1, ['academic_year_id' => 10]);
        $this->promote();
        $after = $service->calculateStudentSubjectsMark(1, ['academic_year_id' => 10]);
        $this->assertSame($before, $after);
        $this->assertCount(1, $after['subjects']);
        $this->assertEquals(100, $after['subjects'][0]['subject_id']);
        $this->assertEquals(75, $after['subjects'][0]['student_total_mark']);
    }

    public function test_default_results_use_current_year_and_do_not_include_old_marks(): void
    {
        $this->promote();
        $result = (new StudentService)->calculateStudentSubjectsMark(1, []);
        $this->assertCount(1, $result['subjects']);
        $this->assertEquals(200, $result['subjects'][0]['subject_id']);
        $this->assertEquals(25, $result['subjects'][0]['student_total_mark']);
    }

    public function test_historical_class_list_includes_promoted_student(): void
    {
        $this->promote();
        $request = Request::create('/api/student-results', 'GET', ['academic_year_id' => 10, 'department_id' => 2, 'school_class_id' => 2, 'section_id' => 2]);
        $user = new \App\Models\User;
        $user->id = 1;
        $user->setRelation('role', new \App\Models\Role(['type' => 'student']));
        $user->setRelation('student', \App\Models\Student::findOrFail(1));
        $request->setUserResolver(fn () => $user);
        $response = (new StudentResultController)->index($request, new StudentService);
        $data = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertCount(1, $data['data']);
        $this->assertEquals(1, $data['data'][0]['student']['id']);
        $this->assertEquals(75, $data['data'][0]['results']['subjects'][0]['student_total_mark']);
    }

    public function test_other_year_semester_and_class_do_not_leak_into_historical_results(): void
    {
        $this->promote();
        $service = new StudentService;
        $this->assertEmpty($service->calculateStudentSubjectsMark(1, ['academic_year_id' => 10, 'semester_id' => 3])['subjects']);
        $this->assertEmpty($service->calculateStudentSubjectsMark(1, ['academic_year_id' => 10, 'school_class_id' => 3])['subjects']);
        $this->assertEmpty($service->calculateStudentSubjectsMark(1, ['academic_year_id' => 10, 'department_id' => 3])['subjects']);
    }

    public function test_shared_activity_definition_uses_mark_rows_historical_class_and_subject(): void
    {
        // Production activities can point to a template context from another class.
        DB::table('academic_contexts')->insert(['id' => 4, 'school_id' => 4, 'department_id' => 2, 'academic_year_id' => 10, 'school_class_id' => 99, 'section_id' => 2, 'semester_id' => 2, 'subject_id' => 999]);
        DB::table('activities')->where('id', 1)->update(['academic_context_id' => 4]);
        $this->promote();
        $result = (new StudentService)->calculateStudentSubjectsMark(1, ['academic_year_id' => 10]);
        $this->assertCount(1, $result['subjects']);
        $this->assertEquals(100, $result['subjects'][0]['subject_id']);
        $this->assertEquals(75, $result['subjects'][0]['student_total_mark']);
    }

    private function setupHistoryWorkflows(): \App\Models\User
    {
        $this->promote();
        foreach ([
            'users (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'staffs (id INTEGER PRIMARY KEY, user_id INTEGER, deleted_at TEXT)',
            'department_staff (department_id INTEGER, staff_id INTEGER)',
            'school_staff (school_id INTEGER, staff_id INTEGER)',
            'statuses (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'attendances (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, date TEXT, subject_type INTEGER, status_id INTEGER, added_by INTEGER, created_at TEXT, deleted_at TEXT)',
            'student_assessments (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, date TEXT, added_by INTEGER, created_at TEXT, deleted_at TEXT)',
            'assessment_details (id INTEGER PRIMARY KEY, student_assessment_id INTEGER, subject_id INTEGER, status TEXT, deleted_at TEXT)',
            'fee_types (id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)',
            'discounts (id INTEGER PRIMARY KEY, title TEXT, amount NUMERIC, type TEXT, deleted_at TEXT)',
            'student_fee_transactions (id INTEGER PRIMARY KEY, student_id INTEGER, academic_context_id INTEGER, fee_type_id INTEGER, discount_id INTEGER, government_discount_percentage NUMERIC, zindany_syase_discount_percentage NUMERIC, shahidana_discount_percentage NUMERIC, personal_discount_amount NUMERIC, debt_amount NUMERIC, credit_amount NUMERIC, date TEXT, added_by INTEGER, created_at TEXT, deleted_at TEXT)',
        ] as $table) {
            DB::statement('CREATE TABLE '.$table);
        }
        DB::table('users')->insert(['id' => 9, 'name' => 'Teacher']);
        DB::table('staffs')->insert(['id' => 9, 'user_id' => 9]);
        DB::table('department_staff')->insert(['staff_id' => 9, 'department_id' => 2]);
        DB::table('school_staff')->insert(['staff_id' => 9, 'school_id' => 4]);
        DB::table('statuses')->insert(['id' => 3, 'name' => 'Present']);
        DB::table('fee_types')->insert([['id' => 5, 'name' => 'Study Fee'], ['id' => 6, 'name' => 'Payment']]);
        DB::table('students')->insert(['id' => 2, 'full_name' => '{"ckb":"Other"}', 'school_id' => 4, 'department_id' => 3, 'current_school_class_id' => 3, 'current_section_id' => 3]);
        foreach ([1, 2] as $contextId) {
            foreach ([1, 2] as $studentId) {
                DB::table('attendances')->insert(['student_id' => $studentId, 'academic_context_id' => $contextId, 'date' => '2026-11-01', 'subject_type' => 1, 'status_id' => 3, 'added_by' => 9]);
                DB::table('student_assessments')->insert(['student_id' => $studentId, 'academic_context_id' => $contextId, 'date' => '2026-11-01', 'added_by' => 9]);
            }
            DB::table('student_fee_transactions')->insert(['student_id' => 1, 'academic_context_id' => $contextId, 'fee_type_id' => 5, 'government_discount_percentage' => $contextId * 10, 'debt_amount' => $contextId * 1000, 'credit_amount' => 0, 'date' => $contextId === 1 ? '2025-11-01' : '2026-11-01', 'added_by' => 9]);
            DB::table('student_fee_transactions')->insert(['student_id' => 1, 'academic_context_id' => $contextId, 'fee_type_id' => 6, 'debt_amount' => 0, 'credit_amount' => $contextId === 1 ? 400 : 200, 'date' => $contextId === 1 ? '2025-11-02' : '2026-11-02', 'added_by' => 9]);
        }
        DB::table('student_fee_transactions')->insert(['student_id' => 2, 'academic_context_id' => 1, 'fee_type_id' => 5, 'debt_amount' => 10000, 'credit_amount' => 0, 'date' => '2025-11-01', 'added_by' => 9]);
        $user = new \App\Models\User;
        $user->id = 1;
        $user->setRelation('role', new \App\Models\Role(['type' => 'student']));
        $user->setRelation('student', \App\Models\Student::findOrFail(1));

        return $user;
    }

    private function historyRequest(array $filters, \App\Models\User $user): Request
    {
        $request = Request::create('/test', 'GET', $filters);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_displayed_balance_includes_old_department_debt_with_each_year_own_discount(): void
    {
        $user = $this->setupHistoryWorkflows();
        $service = new StudentService;
        $all = $service->getDebtAndCreditBalance($user->student, true);
        $this->assertEquals(2500, $all['debt_after_all_discounts']);
        $this->assertEquals(600, $all['total_credit']);
        // The existing login/payment gate remains based on the current year.
        $current = $service->getDebtAndCreditBalance($user->student);
        $this->assertEquals(1600, $current['debt_after_all_discounts']);
        $this->assertEquals(200, $current['total_credit']);
    }

    public function test_fee_history_returns_own_old_department_records_and_historical_class_names(): void
    {
        $user = $this->setupHistoryWorkflows();
        $controller = new \App\Http\Controllers\Api\StudentFeeTransactionReportController;
        $all = $controller->show($this->historyRequest([], $user), '1')->getData(true)['data'];
        $this->assertCount(4, $all['transactions']);
        $this->assertEquals(-1900, $all['balance_summary']['remaining_balance']);
        $other = $controller->show($this->historyRequest([], $user), '2')->getData(true)['data'];
        $this->assertEmpty($other['transactions']);
        $report = $controller->index($this->historyRequest(['start_date' => '2025-11-01', 'end_date' => '2025-11-30', 'academic_year_id' => 10], $user))->getData(true)['data'];
        $this->assertCount(1, $report);
        $this->assertEquals('Class 2', $report[0]['school_class_name']);
        $this->assertEquals('Section 2', $report[0]['section_name']);
    }

    public function test_old_attendance_remains_visible_only_to_its_student_and_respects_year_filter(): void
    {
        $user = $this->setupHistoryWorkflows();
        $logger = $this->createMock(\App\Services\ActionLogService::class);
        $controller = new \App\Http\Controllers\Api\AttendanceController($logger);
        $result = $controller->getAttendanceReport($this->historyRequest(['year' => 2026, 'month' => 11, 'academic_year_id' => 10], $user))->getData(true)['data']['data'];
        $this->assertCount(1, $result);
        $this->assertEquals(1, $result[0]['student']['id']);
        $this->assertEquals(10, $result[0]['academic_context']['academic_year']['id']);
        $this->assertEquals(2, $result[0]['academic_context']['school_class']['id']);
    }

    public function test_old_assessments_remain_visible_without_exposing_other_students(): void
    {
        $user = $this->setupHistoryWorkflows();
        $controller = new \App\Http\Controllers\Api\StudentAssessmentController;
        $result = $controller->index($this->historyRequest(['academic_year_id' => 10], $user))->getData(true)['data']['data'];
        $this->assertCount(1, $result);
        $this->assertEquals(1, $result[0]['student_id']);
        $this->assertEquals(1, $result[0]['academic_context_id']);
    }

    public function test_per_student_assessment_list_defaults_to_active_year(): void
    {
        $user = $this->setupHistoryWorkflows();
        $result = (new \App\Http\Controllers\Api\StudentAssessmentController)->getPerStudentData($this->historyRequest([], $user), '1')->getData(true)['data'];
        $this->assertCount(1, $result);
        $this->assertEquals(2, $result[0]['academic_context_id']);
    }

    public function test_staff_history_scope_keeps_department_permissions_and_old_student_lookup(): void
    {
        $this->setupHistoryWorkflows();
        $user = new \App\Models\User;
        $user->id = 9;
        $user->setRelation('role', new \App\Models\Role(['type' => 'staff']));
        $user->setRelation('staff', \App\Models\Staff::findOrFail(9));
        $records = \App\Helpers\StudentHistoryScope::apply(\App\Models\StudentAssessment::query(), $user)->get();
        $this->assertCount(2, $records);
        $this->assertEquals([1], $records->pluck('academic_context_id')->unique()->values()->all());
        $result = (new \App\Http\Controllers\Api\StudentAssessmentController)->getPerStudentData($this->historyRequest(['academic_year_id' => 10], $user), '1')->getData(true)['data'];
        $this->assertCount(1, $result);
        $this->assertEquals(1, $result[0]['academic_context_id']);
    }

    public function test_editing_an_old_mark_preserves_its_original_class_after_promotion(): void
    {
        $this->setupHistoryWorkflows();
        $user = new \App\Models\User;
        $user->id = 9;
        $user->setRelation('role', new \App\Models\Role(['type' => 'staff']));
        $user->setRelation('staff', \App\Models\Staff::findOrFail(9));
        $logger = $this->createMock(\App\Services\ActionLogService::class);
        $logger->expects($this->once())->method('log');
        $markId = DB::table('student_activities')->where('activity_id', 1)->value('id');
        $controller = new \App\Http\Controllers\Api\StudentActivityController($logger);
        $response = $controller->update($this->historyRequest(['student_id' => 1, 'activity_id' => 1, 'subject_id' => 100, 'mark' => 80], $user), (string) $markId);
        $this->assertSame(200, $response->getStatusCode());
        $mark = DB::table('student_activities')->where('id', $markId)->first();
        $this->assertEquals(80, $mark->mark);
        $this->assertEquals(2, $mark->school_class_id);
        $this->assertEquals(3, DB::table('students')->where('id', 1)->value('current_school_class_id'));
    }

    public function test_student_can_read_own_old_marks_but_not_another_students_mark(): void
    {
        $user = $this->setupHistoryWorkflows();
        DB::table('student_activities')->update(['added_by' => 9]);
        $logger = $this->createMock(\App\Services\ActionLogService::class);
        $controller = new \App\Http\Controllers\Api\StudentActivityController($logger);
        $markId = DB::table('student_activities')->where('activity_id', 1)->value('id');
        $result = $controller->show($this->historyRequest([], $user), (string) $markId)->getData(true)['data'];
        $this->assertEquals(2, $result['school_class_id']);
        $this->assertEquals(1, $result['student_id']);
        DB::table('student_activities')->where('id', $markId)->update(['student_id' => 2]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->show($this->historyRequest([], $user), (string) $markId);
    }

    public function test_transaction_list_filters_year_and_returns_historical_class_context(): void
    {
        $user = $this->setupHistoryWorkflows();
        $request = $this->historyRequest(['start_date' => '2025-01-01', 'end_date' => '2026-12-31', 'academic_year_id' => 10], $user);
        $data = (new \App\Http\Controllers\Api\StudentFeeTransactionController)->index($request)->getData(true)['data'];
        $this->assertEquals(2, $data['total']);
        foreach ($data['data'] as $transaction) {
            $this->assertEquals(1, $transaction['student_id']);
            $this->assertEquals(2, $transaction['academic_context']['school_class']['id']);
        }
    }

    public function test_empty_results_are_not_reported_as_passed_in_detail_or_class_list(): void
    {
        $user = $this->setupHistoryWorkflows();
        DB::table('student_activities')->delete();
        $controller = new StudentResultController;
        $detail = $controller->show($this->historyRequest(['academic_year_id' => 11], $user), 1, new StudentService)->getData(true)['data'];
        $this->assertEmpty($detail['results']['subjects']);
        $this->assertFalse($detail['is_passed']);
        $this->assertFalse($detail['is_evaluated']);
        $list = $controller->index($this->historyRequest(['academic_year_id' => 11, 'department_id' => 3, 'school_class_id' => 3, 'section_id' => 3], $user), new StudentService)->getData(true)['data'];
        $this->assertCount(1, $list);
        $this->assertFalse($list[0]['student']['is_passed']);
        $this->assertFalse($list[0]['student']['is_evaluated']);
    }

    public function test_student_cannot_read_another_students_results(): void
    {
        $user = $this->setupHistoryWorkflows();
        $service = $this->createMock(StudentService::class);
        $service->expects($this->never())->method('calculateStudentSubjectsMark');
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new StudentResultController)->show($this->historyRequest(['academic_year_id' => 11], $user), 2, $service);
    }

    public function test_student_keeps_own_historical_results_and_current_result_status(): void
    {
        $user = $this->setupHistoryWorkflows();
        $controller = new StudentResultController;
        $old = $controller->show($this->historyRequest(['academic_year_id' => 10], $user), 1, new StudentService)->getData(true)['data'];
        $current = $controller->show($this->historyRequest(['academic_year_id' => 11], $user), 1, new StudentService)->getData(true)['data'];
        $this->assertTrue($old['is_passed']);
        $this->assertEquals(75, $old['results']['subjects'][0]['student_total_mark']);
        $this->assertFalse($current['is_passed']);
        $this->assertTrue($current['is_evaluated']);
        $this->assertEquals(25, $current['results']['subjects'][0]['student_total_mark']);
    }

    public function test_student_class_result_list_contains_only_own_results(): void
    {
        $user = $this->setupHistoryWorkflows();
        DB::table('student_class_subjects')->insert(['student_id' => 2, 'academic_context_id' => 2]);
        $list = (new StudentResultController)->index($this->historyRequest(['academic_year_id' => 11, 'department_id' => 3, 'school_class_id' => 3, 'section_id' => 3], $user), new StudentService)->getData(true)['data'];
        $this->assertCount(1, $list);
        $this->assertEquals(1, $list[0]['student']['id']);
    }

    private function oldDepartmentStaffUser(): \App\Models\User
    {
        $user = new \App\Models\User;
        $user->id = 9;
        $user->setRelation('role', new \App\Models\Role(['type' => 'staff']));
        $user->setRelation('staff', \App\Models\Staff::findOrFail(9));

        return $user;
    }

    public function test_staff_can_read_authorized_old_department_results_but_not_new_department_results(): void
    {
        $this->setupHistoryWorkflows();
        $user = $this->oldDepartmentStaffUser();
        $controller = new StudentResultController;
        $old = $controller->show($this->historyRequest(['academic_year_id' => 10], $user), 1, new StudentService)->getData(true)['data'];
        $this->assertEquals(75, $old['results']['subjects'][0]['student_total_mark']);
        $this->assertTrue($old['is_passed']);
        $this->assertTrue($old['is_evaluated']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->show($this->historyRequest(['academic_year_id' => 11], $user), 1, new StudentService);
    }

    public function test_staff_cannot_read_results_from_another_school(): void
    {
        $this->setupHistoryWorkflows();
        DB::table('students')->insert(['id' => 3, 'school_id' => 99, 'department_id' => 2, 'current_school_class_id' => 2, 'current_section_id' => 2]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        (new StudentResultController)->show($this->historyRequest(['academic_year_id' => 10], $this->oldDepartmentStaffUser()), 3, new StudentService);
    }

    public function test_staff_result_calculation_does_not_include_another_departments_marks_in_same_year(): void
    {
        $this->setupHistoryWorkflows();
        DB::table('academic_contexts')->where('id', 1)->update(['academic_year_id' => 11]);
        $result = (new StudentResultController)->show($this->historyRequest(['academic_year_id' => 11], $this->oldDepartmentStaffUser()), 1, new StudentService)->getData(true)['data'];
        $this->assertSame([100], array_column($result['results']['subjects'], 'subject_id'));
        $this->assertEquals(75, $result['results']['subjects'][0]['student_total_mark']);
    }

    public function test_staff_cannot_request_another_departments_class_result_list(): void
    {
        $this->setupHistoryWorkflows();
        try {
            (new StudentResultController)->index($this->historyRequest(['academic_year_id' => 11, 'department_id' => 3, 'school_class_id' => 3, 'section_id' => 3], $this->oldDepartmentStaffUser()), new StudentService);
            $this->fail('Expected the unauthorized department to be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }
}
