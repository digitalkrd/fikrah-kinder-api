<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\{
    AcademicYearController,
    ActionLogController,
    ActivityController,
    AttendanceController,
    AuthController,
    DepartmentController,
    GuardianController,
    HomeworkController,
    LanguageController,
    NotificationController,
    ReligionController,
    SchoolClassController,
    SchoolController,
    SectionController,
    SemesterController,
    SettingController,
    ShiftController,
    StaffController,
    StatusController,
    StudentController,
    StudentAssessmentController,
    StudentActivityController,
    SubjectController
};


Route::middleware(['locale'])->group(function () {

    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'throttle:200,1'])->group(function () {
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::controller(ActionLogController::class)->prefix('action-logs')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(ActivityController::class)->prefix('activities')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(AttendanceController::class)->prefix('attendances')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(DepartmentController::class)->prefix('departments')->group(function () {
            Route::get('/', 'index');
            Route::get('/list', 'getDepartmentList');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(GuardianController::class)->prefix('guardians')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(HomeworkController::class)->prefix('homeworks')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(LanguageController::class)->prefix('languages')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(NotificationController::class)->prefix('notifications')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(ReligionController::class)->prefix('religions')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(SchoolClassController::class)->prefix('school-classes')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(SchoolController::class)->prefix('schools')->group(function () {
            Route::get('/', 'index');
            Route::get('/list', 'getSchoolList');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(SectionController::class)->prefix('sections')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(SemesterController::class)->prefix('semesters')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(SettingController::class)->prefix('settings')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(ShiftController::class)->prefix('shifts')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(StaffController::class)->prefix('staffs')->group(function () {
            Route::post('assign-class-and-subjects', 'assignClassAndSubjects');
            Route::post('assign-to-classes', 'assignToClasses');
            Route::post('assign-to-subjects', 'assignToSubjects');
            Route::post('remove-classes', 'removeClasses');
            Route::post('remove-subjects', 'removeSubjects');
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(StudentController::class)->prefix('students')->group(function () {
            Route::post('assign-class-and-subjects', 'assignClassAndSubjects');
            Route::post('assign-to-class', 'assignToClass');
            Route::post('assign-to-subjects', 'assignToSubjects');
            Route::post('remove-classes', 'removeClasses');
            Route::post('remove-subjects', 'removeSubjects');
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(StudentAssessmentController::class)->prefix('student-assesments')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(StudentActivityController::class)->prefix('student-activities')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(SubjectController::class)->prefix('subjects')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(AcademicYearController::class)->prefix('academic-years')->group(function () {
            Route::get('/', 'index');
            Route::get('/list', 'getAcademicYearList');
            Route::post('/', 'store');
            Route::get('{id}', 'show');
            Route::post('{id}', 'update');
            Route::delete('{id}', 'destroy');
        });

        Route::controller(StatusController::class)->prefix('statuses')->group(function () {
            Route::get('/', 'index');
        });
    });
});
