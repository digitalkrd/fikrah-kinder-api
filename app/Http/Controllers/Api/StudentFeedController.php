<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use Carbon\Carbon;
use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Models\Homework;
use App\Enums\StatusEnum;
use App\Models\Timetable;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Enums\TimetableTypeEnum;
use App\Helpers\PermissionHelper;
use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StudentFeedController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }


        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeedFilters($user);

        $academicYear = AcademicYear::where('status_id', StatusEnum::ACTIVE)
            ->when(
                $isStudent,
                fn($q) => $q->where('school_id', $schoolId),   // If true (Student)
                fn($q) => $q->whereIn('school_id', $schoolId) // If false (Staff/Admin)
            )
            ->first();

        if (!$academicYear) {
            return ApiResponseService::error([], 'There isn`t any active academic year.', 400);
        }

        if (!$isStudent) {
            return ApiResponseService::error(
                null,
                'Unauthorized',
                403
            );
        }
        // Fetch the student and filter their classSubjects' academicContext accordingly
        $student = Student::with([
            'schoolClass:id,name',
            'section:id,name',
            'school:id,name',
            'department:id,name',
            'addedBy:id,name',
            'status:id,name',
            'attachments',
            'classSubjects.academicContext' => function ($q) use ($isStudent, $departmentId, $schoolId, $filters, $user) {
                AcademicYearScope::context($q);
                $q->with([
                    'subject:id,name',
                    'schoolClass:id,name',
                    'section:id,name',
                    'school:id,name',
                    'academicYear:id,title',
                    'department:id,name',
                ])
                    ->when($departmentId && $schoolId, function ($q) use ($isStudent, $departmentId, $schoolId, $user) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);

                        if ($isStudent) {
                            $student = $user->student; // fetch authenticated student model
                            $q->where('school_class_id', $student->current_school_class_id)
                                ->where('section_id', $student->current_section_id);
                        }
                    })
                    ->when(!empty($filters['semester_id']), function ($q) use ($filters) {
                        $q->where('semester_id', $filters['semester_id']);
                    });
            }
        ])->where('user_id', $user->id)->firstOrFail();

        // Extract subject objects with id and name from filtered academicContexts
        $subjects = $student->classSubjects
            ->pluck('academicContext.subject')
            ->filter()
            ->unique('id')
            ->values()
            ->map(function ($subject) {
                return [
                    'id' => $subject->id,
                    'name' => $subject->name,
                ];
            });

        $subjectIds = $subjects->pluck('id');

        $subjectData = Subject::query()
            ->with([
                'moduleDescriptorAttachment',
                'bolognaProcessProgramAttachment',
            ])
            ->select('id', 'name', 'credit', 'module_code')
            ->whereIn('id', $subjectIds)
            ->get();

        $department = Department::query()
            ->with(['school:id,name', 'academicYear:id,title', 'moduleAttachment'])
            ->withCount('departmentSchoolClassPrices')
            ->findOrFail($student->department_id);

        $data = [
            'subjects' => $subjectData,
            'student' => $student,
            'department' => $department,
        ];
        // Fetch homeworks that match the subjects and context filters

        if (PermissionHelper::hasPermission($user, ['view student homework'])) {
            $data['homework'] = $this->getHomework($filters, $isStudent, $departmentId, $schoolId, $student, $subjectIds);
        }

        if (PermissionHelper::hasPermission($user, ['view student timetable'])) {
            $data['timetables'] = $this->getTimetable($filters, $isStudent, $departmentId, $schoolId, $academicYear);
        }

        if (PermissionHelper::hasPermission($user, ['view student attendance'])) {
            $data['attendance'] = $this->getAttendance($filters, $isStudent, $departmentId, $schoolId, $student, $subjectIds);
        }

        // Remove academicContext from student.classSubjects
        // $student->classSubjects->each(function ($classSubject) {
        //     unset($classSubject->academicContext);
        // });

        // $student->each(function ($student) {
        //     unset($student->classSubjects);
        // });

        //unset($student->classSubjects);
        // Remove academicContext from each homework item


        return ApiResponseService::success($data, 'Student feed fetched successfully');
    }


    private function getHomework($filters, $isStudent, $departmentId, $schoolId, $student, $subjectIds)
    {
        $homeworks = Homework::query()
            ->when($isStudent, fn ($query) => $query->notPastDue())
            ->tap(fn ($query) => AcademicYearScope::apply($query))
            ->with([
                'academicContext.semester:id,name',
                'academicContext.department:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'status:id,name',
                'addedBy:id,name',
                'attachments',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $student, $subjectIds) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId, $student, $subjectIds) {
                    $q->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);

                    if ($isStudent) {
                        $q->where('school_class_id', $student->current_school_class_id)
                            ->where('section_id', $student->current_section_id)
                            ->whereIn('subject_id', $subjectIds);
                    }
                });
            })
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', fn($q) => $q->where('semester_id', $filters['semester_id']));
            })
            ->when(!empty($filters['start_date']), fn($q) => $q->where('created_at', '>=', $filters['start_date']))
            ->when(!empty($filters['end_date']), fn($q) => $q->where('created_at', '<=', $filters['end_date']))
            ->where('status_id', StatusEnum::APPROVED->value)
            ->orderByDesc('created_at')
            ->get();

        $homeworks->each(function ($homework) {
            unset($homework->academicContext);
        });

        return $homeworks;
    }


    private function getTimetable($filters, $isStudent, $departmentId, $schoolId, $academicYear)
    {
        $isStaffTeacher = false;
        $allowedTypes = TimetableTypeEnum::filteredValues($isStudent, $isStaffTeacher);
        $allowedTypeIds = array_column($allowedTypes, 'id');

        $timetables = Timetable::query()
            ->with([
                'academicContext.academicYear:id,title',
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'attachment'
            ])
            ->whereIn('type', $allowedTypeIds)
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->when(!empty($filters['semester_id']), fn($query) => $query->whereHas('academicContext', fn($q) => $q->where('semester_id', $filters['semester_id'])))
            ->when($academicYear, fn($query) => $query->whereHas('academicContext', fn($q) => $q->where('academic_year_id', $academicYear->id)))
            ->orderBy('sort')
            ->get();

        $timetables->each(function ($timetable) {
            unset($timetable->academicContext);
        });

        return $timetables;
    }


    private function getAttendance($filters, $isStudent, $departmentId, $schoolId, $student, $subjectIds)
    {
        $attendances = Attendance::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query))
            ->with([
                'academicContext.semester:id,name',
                'academicContext.department:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'status:id,name',
                'addedBy:id,name',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $student, $subjectIds) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId, $student, $subjectIds) {
                    $q->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);

                    if ($isStudent) {
                        $q->where('school_class_id', $student->current_school_class_id)
                            ->where('section_id', $student->current_section_id)
                            ->whereIn('subject_id', $subjectIds);
                    }
                });
            })
            ->when(!empty($filters['semester_id']), fn($q) => $q->whereHas('academicContext', fn($q2) => $q2->where('semester_id', $filters['semester_id'])))
            ->when(!empty($filters['start_date']), fn($q) => $q->where('date', '>=', $filters['start_date']))
            ->when(!empty($filters['end_date']), fn($q) => $q->where('date', '<=', $filters['end_date']))
            ->where('student_id', $student->id)
            ->orderByDesc('date')
            ->get();

        $attendances->each(function ($attendance) {
            unset($attendance->academicContext);
        });

        return $attendances;
    }


    private function getStudentFeedFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
