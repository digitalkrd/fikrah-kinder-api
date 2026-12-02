<?php

use App\Http\Controllers\Api\{
    AcademicYearController,
    ActionLogController,
    ActivityController,
    AssessmentStatusController,
    AttendanceController,
    AuthController,
    DepartmentController,
    DepartmentSchoolClassPriceController,
    DiscountController,
    ExpectedPaymentPercentageController,
    GuardianController,
    HomeworkController,
    LanguageController,
    NotificationController,
    PermissionGroupController,
    ReligionController,
    RoleController,
    SchoolClassController,
    SchoolController,
    SectionController,
    SemesterController,
    SettingController,
    ShiftController,
    StaffAttendanceController,
    StaffController,
    StatusController,
    StudentController,
    StudentAssessmentController,
    StudentActivityController,
    SubjectController,
    TimetableController,
    ExpenseController,
    ExpenseTypeController,
    FeeTypeController,
    ProfitFeeTransactionController,
    StudentFeedController,
    StudentFeeTransactionController,
    StudentFeeTransactionReportController,
    DashboardController,
    FeedbackQuestionController,
    LeaveRequestController,
    NationalityController,
    QualityAssuranceController,
    StaffSalaryTransactionController,
    StudentFeedbackController,
    StudentImportController,
    StudentResultController,
    WarehouseController,
};
use App\Http\Controllers\Api\StudentFeeTransactionImportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::middleware(['locale'])->group(function () {

    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'throttle:200,1', 'student-staff', 'tenant-input', 'academic-year-write'])->group(function () {
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/change-language', [AuthController::class, 'changeLanguage']);
        Route::post('/update-profile-image', [AuthController::class, 'updateProfileImage']);

        Route::controller(ActionLogController::class)->prefix('action-logs')->middleware('super-admin')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(ActivityController::class)->prefix('activities')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view activity');
            Route::get('/list', 'getActivityList');
            Route::post('/', 'store')->middleware('hasPermission:add activity');
            Route::get('{id}', 'show')->middleware('hasPermission:view activity');
            Route::post('{id}', 'update')->middleware('hasPermission:edit activity');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete activity');
        });


        Route::controller(AttendanceController::class)->prefix('attendances')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view attendance');
            Route::post('/', 'store')->middleware('hasPermission:add attendance');
            Route::get('/report', 'getAttendanceReport')->middleware('hasPermission:view attendance');
            Route::get('{id}', 'show')->middleware('hasPermission:view attendance|view student attendance');
            Route::post('{id}', 'update')->middleware('hasPermission:edit attendance');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete attendance');
        });


        Route::controller(DepartmentController::class)->prefix('departments')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view department');
            Route::get('/list', 'getDepartmentList');
            Route::post('/', 'store')->middleware('hasPermission:add department');
            Route::get('{id}', 'show')->middleware('hasPermission:view department');
            Route::post('{id}', 'update')->middleware('hasPermission:edit department');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete department');
        });

        Route::controller(GuardianController::class)->prefix('guardians')->middleware('super-admin')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(HomeworkController::class)->prefix('homeworks')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view homework');
            Route::post('/', 'store')->middleware('hasPermission:add homework');
            Route::post('/update-status', 'updateStatus')->middleware('hasPermission:update homework status');
            Route::get('{id}', 'show')->middleware('hasPermission:view homework');
            Route::post('{id}', 'update')->middleware('hasPermission:edit homework');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete homework');
        });


        Route::controller(LanguageController::class)->prefix('languages')->group(function () {
            Route::get('/', 'index')->middleware('super-admin');
            Route::get('/list', 'getLanguageList');
            Route::post('/', 'store')->middleware('super-admin');
            Route::get('{id}', 'show')->middleware('super-admin');
            Route::post('{id}', 'update')->middleware('super-admin');
            Route::delete('{id}', 'destroy')->middleware('super-admin');
        });

        Route::controller(ExpectedPaymentPercentageController::class)->prefix('expected-payment-percentages')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view department class price');
            Route::post('/', 'store')->middleware('hasPermission:add department class price');
            Route::get('{id}', 'show')->middleware('hasPermission:view department class price');
            Route::post('{id}', 'update')->middleware('hasPermission:edit department class price');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete department class price');
        });

        Route::controller(NotificationController::class)->prefix('notifications')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view notification');
            Route::get('/list', 'getNotificationList');
            Route::post('/', 'store')->middleware('hasPermission:add notification');
            Route::get('{id}', 'show')->middleware('hasPermission:view notification');
            Route::post('{id}', 'update')->middleware('hasPermission:edit notification');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete notification');
        });


        Route::controller(StaffSalaryTransactionController::class)->prefix('staff-salary-transactions')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view staff salary transaction');
            Route::get('/staff-list', 'getStaffList')->middleware('hasPermission:view staff salary transaction');
            Route::post('/add-permanent-staff', 'permanentStaffStore')->middleware('hasPermission:add staff salary transaction');
            Route::post('/', 'store')->middleware('hasPermission:add staff salary transaction');
            Route::get('{id}', 'show')->middleware('hasPermission:view staff salary transaction');
            Route::post('{id}', 'update')->middleware('hasPermission:edit staff salary transaction');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete staff salary transaction');
        });


        Route::controller(ReligionController::class)->prefix('religions')->group(function () {
            Route::get('/', 'index')->middleware('super-admin');
            Route::get('/list', 'getReligionList');
            Route::post('/', 'store')->middleware('super-admin');
            Route::get('{id}', 'show')->middleware('super-admin');
            Route::post('{id}', 'update')->middleware('super-admin');
            Route::delete('{id}', 'destroy')->middleware('super-admin');
        });

        Route::controller(SchoolClassController::class)->prefix('school-classes')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view class');
            Route::get('/list', 'getSchoolClassList');
            Route::post('/', 'store')->middleware('hasPermission:add class');
            Route::get('{id}', 'show')->middleware('hasPermission:view class');
            Route::post('{id}', 'update')->middleware('hasPermission:edit class');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete class');
        });


        Route::controller(SchoolController::class)->prefix('schools')->group(function () {
            Route::get('/', 'index')->middleware('super-admin');
            Route::get('/list', 'getSchoolList');
            Route::get('/acadmeic-kinds', 'getAcademicKinds');
            Route::post('/', 'store')->middleware('super-admin');
            Route::get('{id}', 'show')->middleware('super-admin');
            Route::post('{id}', 'update')->middleware('super-admin');
            Route::delete('{id}', 'destroy')->middleware('super-admin');
        });

        Route::controller(SectionController::class)->prefix('sections')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view section');
            Route::get('/list', 'getSectionList');
            Route::post('/', 'store')->middleware('hasPermission:add section');
            Route::get('{id}', 'show')->middleware('hasPermission:view section');
            Route::post('{id}', 'update')->middleware('hasPermission:edit section');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete section');
        });


        Route::controller(SemesterController::class)->prefix('semesters')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view semester');
            Route::get('/list', 'getSemesterList');
            Route::post('/', 'store')->middleware('hasPermission:add semester');
            Route::get('{id}', 'show')->middleware('hasPermission:view semester');
            Route::post('{id}', 'update')->middleware('hasPermission:edit semester');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete semester');
        });

        Route::controller(SettingController::class)->prefix('settings')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view setting');
            Route::get('/list', 'getSettingList');
            Route::post('/', 'store')->middleware('hasPermission:edit setting');
            Route::get('{id}', 'show')->middleware('hasPermission:view setting');
            Route::post('{id}', 'update')->middleware('hasPermission:edit setting');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete setting');
        });


        Route::controller(ShiftController::class)->prefix('shifts')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view setting');
            Route::get('/list', 'getShiftList');
            Route::post('/', 'store')->middleware('hasPermission:edit setting');
            Route::get('{id}', 'show')->middleware('hasPermission:view setting');
            Route::post('{id}', 'update')->middleware('hasPermission:edit setting');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete setting');
        });

        Route::controller(StaffController::class)->prefix('staffs')->group(function () {
            //Route::post('assign-classes', 'assignClasses')->middleware('hasPermission:assign staff class');
            Route::post('assign-subjects', 'assignSubjects')->middleware('hasPermission:assign staff subject');
            Route::post('update-hr-details/{id}', 'updateHrDetails')->middleware('hasPermission:edit salary details');
            Route::get('get-hr-details-staff-list', 'getHrDetailsStaffList')->middleware('hasPermission:edit salary details');
            Route::get('feedback-staff-list', 'getStaffFeedbackList');
            Route::get('list', 'getStaffList');
            // Route::post('assign-to-classes', 'assignToClasses');
            // Route::post('assign-to-subjects', 'assignToSubjects');
            // Route::post('remove-classes', 'removeClasses');
            // Route::post('remove-subjects', 'removeSubjects');
            Route::get('/', 'index')->middleware('hasPermission:view staff');
            Route::get('/certificates', 'getCertificates');
            Route::get('/staff-type-list', 'getStaffTypeList');
            Route::get('/get-accountant-list', 'getAccountantList');
            Route::post('/', 'store')->middleware('hasPermission:add staff');
            Route::get('{id}', 'show')->middleware('hasPermission:view staff');
            Route::post('{id}', 'update')->middleware('hasPermission:edit staff');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete staff');
        });

        Route::controller(StudentController::class)->prefix('students')->group(function () {
            Route::post('assign-classes', 'assignClasses')->middleware('hasPermission:assign student class');
            Route::post('assign-subjects', 'assignSubjects')->middleware('hasPermission:assign student subject');
            // Route::post('assign-to-class', 'assignToClass');
            // Route::post('assign-to-subjects', 'assignToSubjects');
            // Route::post('remove-classes', 'removeClasses');
            // Route::post('remove-subjects', 'removeSubjects');
            Route::post('/export', 'exportStudents')->middleware('hasPermission:view student');
            Route::get('/', 'index')->middleware('hasPermission:view student');
            Route::get('list', 'getStudentList');
            Route::post('/', 'store')->middleware('hasPermission:add student');
            Route::get('{id}', 'show')->middleware('hasPermission:view student');
            Route::post('update-status', 'updateStatus')->middleware('hasPermission:edit student');
            Route::post('duplicate-semester-subjects', 'duplicateSemesterSubjects')->middleware('hasPermission:assign student subject');
            Route::post('{id}', 'update')->middleware('hasPermission:edit student');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete student');
        });

        Route::controller(StudentAssessmentController::class)->prefix('student-assesments')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view student assessment');
            Route::get('/student/{studentId}', 'getPerStudentData')->middleware('hasPermission:view each student assessment|view assessment');
            Route::post('/', 'store')->middleware('hasPermission:add student assessment');
            Route::get('{id}', 'show')->middleware('hasPermission:view student assessment');
            Route::post('{id}', 'update')->middleware('hasPermission:edit student assessment');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete student assessment');
        });

        Route::controller(DepartmentSchoolClassPriceController::class)->prefix('department-school-class-prices')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view department class price');
            Route::post('/', 'store')->middleware('hasPermission:add department class price');
            Route::get('{id}', 'show')->middleware('hasPermission:view department class price');
            Route::post('{id}', 'update')->middleware('hasPermission:edit department class price');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete department class price');
        });

        Route::controller(DiscountController::class)->prefix('discounts')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view discount');
            Route::get('/list', 'getDiscountList');
            Route::post('/', 'store')->middleware('hasPermission:add discount');
            Route::get('{id}', 'show')->middleware('hasPermission:view discount');
            Route::post('{id}', 'update')->middleware('hasPermission:edit discount');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete discount');
        });

        Route::controller(ProfitFeeTransactionController::class)->prefix('profit-fee-transactions')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view profit fee transaction');
            Route::post('/', 'store')->middleware('hasPermission:add profit fee transaction');
            Route::get('{id}', 'show')->middleware('hasPermission:view profit fee transaction');
            Route::post('{id}', 'update')->middleware('hasPermission:edit profit fee transaction');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete profit fee transaction');
        });

        Route::controller(StudentFeeTransactionController::class)->prefix('student-fee-transactions')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view student fee transaction');
            Route::post('/', 'store')->middleware('hasPermission:add student fee transaction');
            Route::get('{id}', 'show')->middleware('hasPermission:view student fee transaction');
            Route::post('{id}', 'update')->middleware('hasPermission:edit student fee transaction');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete student fee transaction');
        });

        Route::controller(StudentFeeTransactionReportController::class)->prefix('student-fee-transaction-reports')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view student fee transaction');
            Route::get('get-per-accountant-report', 'getPerAccountantReport')->middleware('hasPermission:view student fee transaction');
            Route::get('{studentId}', 'show')->middleware('hasPermission:view student fee transaction');
        });

        Route::controller(FeeTypeController::class)->prefix('fee-types')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view fee type');
            Route::get('/list', 'getFeeTypeList');
            Route::post('/', 'store')->middleware('hasPermission:add fee type');
            Route::get('{id}', 'show')->middleware('hasPermission:view fee type');
            Route::post('{id}', 'update')->middleware('hasPermission:edit fee type');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete fee type');
        });

        Route::controller(StudentActivityController::class)->prefix('student-activities')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view student activity');
            Route::get('/get-bulk-data', 'getStudentsWithActivities')->middleware('hasPermission:add student activity');
            Route::get('/get-data-by-subject', 'getStudentsActivitiesBySubject')->middleware('hasPermission:view student activity');
            Route::post('/upsert-bulk-data', 'bulkUpsertStudentActivities')->middleware('hasPermission:add student activity');
            Route::post('/', 'store')->middleware('hasPermission:add student activity');
            Route::get('{id}', 'show')->middleware('hasPermission:view student activity');
            Route::post('{id}', 'update')->middleware('hasPermission:edit student activity');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete student activity');
        });

        Route::controller(SubjectController::class)->prefix('subjects')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view subject');
            Route::get('/list', 'getSubjectList');
            Route::get('/types', 'getSubjectTypes');
            Route::post('/', 'store')->middleware('hasPermission:add subject');
            Route::get('{id}', 'show')->middleware('hasPermission:view subject');
            Route::post('{id}', 'update')->middleware('hasPermission:edit subject');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete subject');
        });


        Route::controller(AcademicYearController::class)->prefix('academic-years')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view academic year');
            Route::get('/list', 'getAcademicYearList');
            Route::post('/', 'store')->middleware('hasPermission:add academic year');
            Route::post('/update-status', 'updateStatus')->middleware('hasPermission:edit academic year');
            Route::post('{id}/lock', 'updateLock')->middleware('hasPermission:edit academic year');
            Route::get('{id}', 'show')->middleware('hasPermission:view academic year');
            Route::post('{id}', 'update')->middleware('hasPermission:edit academic year');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete academic year');
        });


        Route::controller(QualityAssuranceController::class)->prefix('quality-assurances')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view quality assurance');
            Route::post('/', 'store')->middleware('hasPermission:add quality assurance');
            Route::get('{id}', 'show')->middleware('hasPermission:view quality assurance');
            Route::post('{id}', 'update')->middleware('hasPermission:edit quality assurance');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete quality assurance');
        });

        Route::controller(RoleController::class)->prefix('roles')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view role');
            Route::get('/list', 'getRoleList');
            Route::get('/types', 'getRoleTypes');
            Route::post('/', 'store')->middleware('hasPermission:add role');
            Route::post('{id}/permissions', 'assignPermissions')->middleware('hasPermission:assign permission');
            Route::get('{id}', 'show')->middleware('hasPermission:view role');
            Route::post('{id}', 'update')->middleware('hasPermission:edit role');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete role');
        });

        Route::controller(TimetableController::class)->prefix('timetables')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view timetable');
            Route::post('/', 'store')->middleware('hasPermission:add timetable');
            Route::get('/timetable-type-list', 'getTimetableTypeList');
            Route::get('{id}', 'show')->middleware('hasPermission:view timetable');
            Route::post('{id}', 'update')->middleware('hasPermission:edit timetable');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete timetable');
        });

        Route::controller(ExpenseController::class)->prefix('expenses')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view expense');
            Route::post('/', 'store')->middleware('hasPermission:add expense');
            Route::get('{id}', 'show')->middleware('hasPermission:view expense');
            Route::post('{id}', 'update')->middleware('hasPermission:edit expense');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete expense');
        });

        Route::controller(ExpenseTypeController::class)->prefix('expense-types')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view expense type');
            Route::get('/list', 'getExpenseTypeList');
            Route::post('/', 'store')->middleware('hasPermission:add expense type');
            Route::get('{id}', 'show')->middleware('hasPermission:view expense type');
            Route::post('{id}', 'update')->middleware('hasPermission:edit expense type');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete expense type');
        });

        Route::controller(StaffAttendanceController::class)->prefix('staff-attendances')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view staff attendance');
            Route::post('/', 'store')->middleware('hasPermission:add staff attendance');
            Route::get('{id}', 'show')->middleware('hasPermission:view staff attendance');
            Route::post('{id}', 'update')->middleware('hasPermission:edit staff attendance');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete staff attendance');
        });

        Route::controller(StudentFeedbackController::class)->prefix('student-feedbacks')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view student feedback');
            Route::get('/student/{studentId}', 'getPerStudentData')->middleware('hasPermission:view student feedback');
            Route::get('/get-staff-statistics', 'getStaffStatistics')->middleware('hasPermission:view student feedback');
            Route::get('/get-staff-statistics/{staffId}', 'getPerStaffData')->middleware('hasPermission:view student feedback');
            Route::post('/', 'store')->middleware('hasPermission:add student feedback');
            Route::get('{id}', 'show')->middleware('hasPermission:view student feedback');
            // Route::post('{id}', 'update')->middleware('hasPermission:edit student feedbacks');
            Route::delete('{studentId}', 'destroy')->middleware('hasPermission:delete student feedback');
        });

        Route::controller(LeaveRequestController::class)->prefix('leave-requests')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view leave request');
            Route::get('/categories', 'getCategories');
            Route::post('/update-status', 'updateStatus')->middleware('hasPermission:update leave request status');
            Route::post('/', 'store')->middleware('hasPermission:add leave request');
            Route::get('{id}', 'show')->middleware('hasPermission:view leave request');
            Route::post('{id}', 'update')->middleware('hasPermission:edit leave request');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete leave request');
        });

        Route::controller(WarehouseController::class)->prefix('warehouses')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view warehouse');
            Route::get('/item-type-list', 'getItemTypeList')->middleware('hasPermission:view warehouse');
            Route::get('/category-list', 'getCategoryList')->middleware('hasPermission:view warehouse');
            Route::post('/', 'store')->middleware('hasPermission:add warehouse');
            Route::get('{id}', 'show')->middleware('hasPermission:view warehouse');
            Route::post('{id}', 'update')->middleware('hasPermission:edit warehouse');
            Route::delete('{id}', 'destroy')->middleware('hasPermission:delete warehouse');
        });

        Route::controller(StudentFeedController::class)->prefix('student-feeds')->group(function () {
            Route::get('/', 'index');
        });

        Route::controller(StudentResultController::class)->prefix('student-results')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view student result');
            Route::get('{id}', 'show')->middleware('hasPermission:view each student result|view mark result');
        });

        Route::controller(DashboardController::class)->prefix('dashboards')->group(function () {
            Route::get('/', 'index')->middleware('hasPermission:view dashboard');
        });

        Route::controller(PermissionGroupController::class)->prefix('permission-groups')->group(function () {
            Route::get('/', 'index');
        });

        Route::controller(StatusController::class)->prefix('statuses')->group(function () {
            Route::get('/', 'index');
        });

        Route::controller(NationalityController::class)->prefix('nationalities')->group(function () {
            Route::get('/list', 'getNationalityList');
        });

        Route::controller(FeedbackQuestionController::class)->prefix('feedback-questions')->group(function () {
            Route::get('/student', 'getStudentFeedbackQuestions');
            Route::get('/answers-list', 'getFeedBackAnswersList');
        });

        Route::controller(AssessmentStatusController::class)->prefix('assessment-statuses')->group(function () {
            Route::get('/list', 'getAssessmentStatusList');
        });

        Route::controller(StudentImportController::class)->prefix('student-imports')->group(function () {
            Route::post('', 'store')->middleware('hasPermission:add student');
        });

        Route::controller(StudentFeeTransactionImportController::class)->prefix('student-fee-transaction-imports')->group(function () {
            Route::post('', 'store')->middleware('hasPermission:add student fee transaction');
        });
    });
});
