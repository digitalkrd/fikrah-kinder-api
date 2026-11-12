<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Helpers\StudentHistoryScope;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Models\Activity;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\StudentActivity;
use Illuminate\Validation\Rule;
use App\Services\ActionLogService;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StudentActivityController extends Controller
{

    public function __construct(
        protected ActionLogService $actionLogService,
    ) {}
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'department_id'    => 'nullable|exists:departments,id',
            'student_ids'      => 'nullable|array',
            'student_ids.*'    => 'integer|exists:students,id',
            'activity_ids'     => 'nullable|array',
            'activity_ids.*'   => 'integer|exists:activities,id',
            'subject_ids'      => 'nullable|array',
            'subject_ids.*'    => 'integer|exists:subjects,id',
            'school_class_ids' => 'nullable|array',
            'school_class_ids.*' => 'integer|exists:school_classes,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        // $studentIds = array_filter((array) $request->input('student_ids', []));
        // $activityIds = array_filter((array) $request->input('activity_ids', []));
        // $subjectIds = array_filter((array) $request->input('subject_ids', []));
        // $schoolClassIds = array_filter((array) $request->input('school_class_ids', []));
        $studentIds = $filters['student_ids'] ?? [];
        $activityIds = $filters['activity_ids'] ?? [];
        $subjectIds = $filters['subject_ids'] ?? [];
        $schoolClassIds = $filters['school_class_ids'] ?? [];
        $locale = app()->getLocale();

        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentActivityFilters($user);

        $activities = StudentActivity::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'activity.academicContext', false, (array) $schoolId))
            ->with([
                'student:id,full_name,current_school_class_id,department_id',
                'activity:id,name,mark',
                'subject:id,name',
                'schoolClass:id,name',
                'addedBy:id,name',
            ])
            ->when($search, function ($q) use ($search, $locale) {
                $q->where(function ($query) use ($search, $locale) {
                    // $query->whereHas('student', fn($q) => $q->whereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]))
                    $query->whereHas('student', fn($q) => $q->whereRaw("full_name::text ILIKE ?", ["%$search%"]))
                        ->orWhereHas('activity', fn($q) => $q->where('name', 'like', "%$search%"))
                        ->orWhere('mark', 'like', "%$search%");
                });
            })
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user, 'activity.academicContext'))
            ->when(!empty($filters['academic_year_id']), fn ($query) => $query->whereHas('activity.academicContext', fn ($context) => $context->where('academic_year_id', $filters['academic_year_id'])))
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('activity.academicContext', function ($q) use ($filters) {
                    $q->where('semester_id', $filters['semester_id']);
                });
            })
            ->when(!empty($filters['department_id']), function ($query) use ($filters) {
                $query->whereHas('activity.academicContext', function ($q) use ($filters) {
                    $q->where('department_id', $filters['department_id']);
                });
            })
            ->when($studentIds, fn($q) => $q->whereIn('student_id', $studentIds))
            ->when($activityIds, fn($q) => $q->whereIn('activity_id', $activityIds))
            // ->when($subjectIds, function ($query) use ($subjectIds) {
            //     $query->whereHas('activity.academicContext', function ($q) use ($subjectIds) {
            //         $q->whereIn('subject_id', $subjectIds);
            //     });
            // })
            //  ->when($schoolClassIds, function ($query) use ($schoolClassIds) {
            //     $query->whereHas('activity.academicContext', function ($q) use ($schoolClassIds) {
            //         $q->whereIn('school_class_id', $schoolClassIds);
            //     });
            // })
            ->when($subjectIds, fn($q) => $q->whereIn('subject_id', $subjectIds))
            ->when($schoolClassIds, fn($q) => $q->whereIn('school_class_id', $schoolClassIds))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($activities, 'Student Activities fetched successfully');
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'activity_id' => 'required|exists:activities,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'mark' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        // Automatically fetch school_class_id from student.current_school_class_id
        $student = Student::findOrFail($data['student_id']);
        $data['school_class_id'] = $student->current_school_class_id;
        $activity = Activity::query()->whereKey($data['activity_id'])
            ->tap(fn ($query) => AcademicYearScope::apply($query))
            ->whereHas('academicContext', fn ($context) => $context
                ->where('school_id', $student->school_id)
                ->where('department_id', $student->department_id))
            ->first();
        if (!$activity) {
            return ApiResponseService::validation(['activity_id' => ['Select an activity from the active academic year and student department.']], __('trans.validation_failed'));
        }


        $exists = StudentActivity::where('student_id', $data['student_id'])
            ->where('activity_id', $data['activity_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('school_class_id', $data['school_class_id'])
            ->exists();

        if ($exists) {
            return ApiResponseService::error([], 'You already added a mark for this student and activity', 400);
        }

        if (!is_null($data['mark'] ?? null)) {

            if ($data['mark'] > $activity->mark) {
                return ApiResponseService::error([], "Mark cannot exceed the activity's maximum value of {$activity->mark}", 400);
            }
        }

        $activity = StudentActivity::create($data);

        return ApiResponseService::success($activity, 'Student Activity created successfully');
    }

    public function getStudentsWithActivities(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'activity_ids' => 'required|array',
            'activity_ids.*' => 'exists:activities,id',
            'subject_id' => 'required|exists:subjects,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'department_id' => 'required|exists:departments,id',
            'semester_id' => 'required|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }
        $user = $request->user();
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $students = Student::query()
            ->with([
                'schoolClass:id,name',
                'section:id,name',
                'department:id,name',
                'classSubjects' => function ($query) use ($userSchoolId, $data) {
                    $query->whereHas('academicContext', function ($q) use ($userSchoolId, $data) {
                        AcademicYearScope::context($q);
                        $q->where('school_id', $userSchoolId)
                            ->where('subject_id', $data['subject_id'])
                            ->where('semester_id', $data['semester_id']);
                    });
                },
            ])
            ->whereHas('classSubjects', function ($query) use ($userSchoolId, $data) {
                $query->whereHas('academicContext', function ($q) use ($userSchoolId, $data) {
                    AcademicYearScope::context($q);
                    $q->where('school_id', $userSchoolId)
                        ->where('subject_id', $data['subject_id'])
                        ->where('semester_id', $data['semester_id']);
                });
            })
            ->where('current_school_class_id', $data['school_class_id'])
            ->where('current_section_id', $data['section_id'])
            ->where('department_id', $data['department_id'])
            ->orderBy('full_name->ckb', 'asc')
            ->get();


        $activities = Activity::whereIn('id', $data['activity_ids'])
            ->tap(fn ($query) => AcademicYearScope::apply($query))
            ->whereHas('academicContext', fn ($context) => $context
                ->where('school_id', $userSchoolId)
                ->where('department_id', $data['department_id']))
            ->get();
        if ($activities->count() !== count(array_unique($data['activity_ids']))) {
            return ApiResponseService::validation(['activity_ids' => ['Select activities from the active academic year and selected department.']], __('trans.validation_failed'));
        }

        $studentActivities = StudentActivity::whereIn('student_id', $students->pluck('id'))
            ->whereIn('activity_id', $activities->pluck('id'))
            ->where('subject_id', $data['subject_id'])
            ->get()
            ->groupBy(fn($sa) => $sa->student_id . '_' . $sa->activity_id);

        $result = $students->map(function ($student) use ($activities, $studentActivities) {
            $activityData = $activities->map(function ($activity) use ($student, $studentActivities) {
                $key = $student->id . '_' . $activity->id;
                $studentActivity = $studentActivities->get($key)?->first();

                return [
                    'activity_id' => $activity->id,
                    'activity_name' => $activity->name,
                    'activity_mark' => $activity->mark,
                    'student_mark' => $studentActivity?->mark,
                ];
            });

            return [
                'student_id' => $student->id,
                'full_name' => $student->full_name,
                'section' => $student->section,
                'schoolClass' => $student->schoolClass,
                'department' => $student->department,
                'activities' => $activityData,
            ];
        });

        return ApiResponseService::success($result, 'Student with activities fetched successfully!');
    }

    public function bulkUpsertStudentActivities(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'subject_id' => 'required|exists:subjects,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'department_id' => 'required|exists:departments,id',
            'students' => 'required|array',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.activities.*.activity_id' => 'required|exists:activities,id',
            'students.*.activities.*.mark' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }
        $user = $request->user();

        $data = $validator->validated();

        $user = $request->user();
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $validStudentIds = Student::query()
            ->whereHas('classSubjects.academicContext', function ($context) use ($userSchoolId, $data) {
                AcademicYearScope::context($context);
                $context->where('school_id', $userSchoolId)
                    ->where('department_id', $data['department_id'])
                    ->where('school_class_id', $data['school_class_id'])
                    ->where('section_id', $data['section_id'])
                    ->where('subject_id', $data['subject_id']);
            })
            ->with([
                'classSubjects' => function ($query) use ($userSchoolId, $data) {
                    $query->whereHas('academicContext', function ($q) use ($userSchoolId, $data) {
                        AcademicYearScope::context($q);
                        $q->where('school_id', $userSchoolId)
                            ->where('subject_id', $data['subject_id']);
                    });
                },
            ])
            ->where('current_school_class_id', $data['school_class_id'])
            ->where('current_section_id', $data['section_id'])
            ->where('department_id', $data['department_id'])
            ->pluck('id');

        // Check if any student_id in input is not in the valid list
        $invalidStudentIds = collect($data['students'])->pluck('student_id')->diff($validStudentIds);
        if ($invalidStudentIds->isNotEmpty()) {
            return ApiResponseService::validation([
                'students' => ['Some student IDs are invalid for the selected class, section, or department.'],
                'invalid_student_ids' => $invalidStudentIds->values(),
            ], __('trans.validation_failed'));
        }

        $activityIds = collect($data['students'])
            ->flatMap(fn($student) => collect($student['activities'])->pluck('activity_id'))
            ->unique()
            ->values();

        $activityMaxMarks = Activity::whereIn('id', $activityIds)
            ->tap(fn ($query) => AcademicYearScope::apply($query))
            ->whereHas('academicContext', fn ($context) => $context
                ->where('school_id', $userSchoolId)
                ->where('department_id', $data['department_id']))
            ->pluck('mark', 'id');
        if ($activityMaxMarks->count() !== $activityIds->count()) {
            return ApiResponseService::validation(['activity_ids' => ['Select activities from the active academic year and selected department.']], __('trans.validation_failed'));
        }

        // Check if any submitted mark exceeds the activity's mark
        $markErrors = [];
        foreach ($data['students'] as $student) {
            foreach ($student['activities'] as $activity) {
                $submittedMark = $activity['mark'];
                $activityId = $activity['activity_id'];
                $maxAllowedMark = $activityMaxMarks[$activityId] ?? null;

                if ($submittedMark !== null && $maxAllowedMark !== null && $submittedMark > $maxAllowedMark) {
                    $markErrors[] = [
                        'student_id' => $student['student_id'],
                        'activity_id' => $activityId,
                        'submitted_mark' => $submittedMark,
                        'max_allowed' => $maxAllowedMark,
                        'message' => "Submitted mark ($submittedMark) exceeds maximum allowed ($maxAllowedMark) for activity ID $activityId."
                    ];
                }
            }
        }

        if (!empty($markErrors)) {
            return ApiResponseService::validation([
                'mark_errors' => $markErrors
            ], __('trans.validation_failed'));
        }

        $oldMarks = StudentActivity::whereIn('student_id', collect($data['students'])->pluck('student_id'))
            ->where('subject_id', $data['subject_id'])
            ->where('school_class_id', $data['school_class_id'])
            ->get(['student_id', 'activity_id', 'mark'])
            ->toArray();

        $upsertData = [];
        foreach ($data['students'] as $student) {
            foreach ($student['activities'] as $activity) {
                $upsertData[] = [
                    'student_id' => $student['student_id'],
                    'activity_id' => $activity['activity_id'],
                    'school_class_id' => $data['school_class_id'],
                    'subject_id' => $data['subject_id'],
                    'mark' => $activity['mark'],
                    'added_by' => $user->id,
                ];
            }
        }

        StudentActivity::upsert(
            $upsertData,
            ['student_id', 'activity_id', 'school_class_id', 'subject_id'], // unique constraint keys
            ['mark', 'added_by', 'updated_at'] // columns to update on conflict
        );

        $this->actionLogService->log(
            oldData: ['marks' => $oldMarks],
            newData: ['marks' => $upsertData],
            action: 'bulk_upsert_student_activities',
            studentId: null, // Set to null because it's a bulk action for many students
            userId: $user->id,
            note: 'Bulk marks upserted for Subject ID: ' . $data['subject_id']
        );

        return ApiResponseService::success([], 'Student activities mark updated successfully');
    }

    public function getStudentsActivitiesBySubject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'activity_ids' => 'required|array',
            'activity_ids.*' => 'exists:activities,id',
            'subject_id' => 'required|exists:subjects,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }
        $user = $request->user();
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();
        $students = Student::query()
            ->with([
                'schoolClass:id,name',
                'section:id,name',
                'department:id,name',
                'classSubjects' => function ($query) use ($userSchoolId, $data) {
                    $query->whereHas('academicContext', function ($q) use ($userSchoolId, $data) {
                        AcademicYearScope::context($q);
                        $q->where('school_id', $userSchoolId)
                            ->where('subject_id', $data['subject_id']);
                    });
                },
            ])
            ->where('current_school_class_id', $data['school_class_id'])
            ->where('current_section_id', $data['section_id'])
            ->where('department_id', $data['department_id'])
            ->orderBy('full_name->ckb', 'asc')
            ->get();

        $activities = Activity::whereIn('id', $data['activity_ids'])
            ->tap(fn ($query) => AcademicYearScope::apply($query))
            ->whereHas('academicContext', fn ($context) => $context
                ->where('school_id', $userSchoolId)
                ->where('department_id', $data['department_id']))
            ->get();
        if ($activities->count() !== count(array_unique($data['activity_ids']))) {
            return ApiResponseService::validation(['activity_ids' => ['Select activities from the active academic year and selected department.']], __('trans.validation_failed'));
        }

        $studentActivities = StudentActivity::whereIn('student_id', $students->pluck('id'))
            ->whereIn('activity_id', $activities->pluck('id'))
            ->where('subject_id', $data['subject_id'])
            ->get()
            ->groupBy(fn($sa) => $sa->student_id . '_' . $sa->activity_id);

        $result = $students->map(function ($student) use ($activities, $studentActivities) {
            $activityData = $activities->map(function ($activity) use ($student, $studentActivities) {
                $key = $student->id . '_' . $activity->id;
                $studentActivity = $studentActivities->get($key)?->first();

                return [
                    'activity_id' => $activity->id,
                    'activity_name' => $activity->name,
                    'activity_mark' => $activity->mark,
                    'student_mark' => $studentActivity?->mark,
                ];
            });

            return [
                'student_id' => $student->id,
                'full_name' => $student->full_name,
                'section' => $student->section,
                'schoolClass' => $student->schoolClass,
                'department' => $student->department,
                'activities' => $activityData,
            ];
        });

        return ApiResponseService::success($result, 'Student activities by subject fetched successfully');
    }


    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentActivityFilters($user);

        $activity = StudentActivity::query()
            ->with([
                'student:id,full_name,current_school_class_id',
                'activity:id,name',
                'subject:id,name',
                'schoolClass:id,name',
                'addedBy:id,name'
            ])
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user, 'activity.academicContext'))
            ->findOrFail($id);

        return ApiResponseService::success($activity, 'Student Activity retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentActivityFilters($user);

        $studentActivity = StudentActivity::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('activity.academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        $oldData = $studentActivity->toArray();

        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'activity_id' => 'required|exists:activities,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'mark' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        // Editing an old mark must preserve the class in which it was earned.
        $data['school_class_id'] = $studentActivity->school_class_id;

        if (!is_null($data['mark'])) {
            $activity = Activity::find($data['activity_id']);

            if ($data['mark'] > $activity->mark) {
                return ApiResponseService::error([], "Mark cannot exceed the activity's maximum value of {$activity->mark}", 400);
            }
        }

        $studentActivity->update($data);
        $updatedStudentActivity = $studentActivity->fresh();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedStudentActivity->toArray(),
            action: 'update_student_activity',
            studentId: $studentActivity->student_id,
            userId: $request->user()->id,
            note: 'Student activity updated from update method of student activity controller'
        );

        return ApiResponseService::success($updatedStudentActivity, 'Student Activity updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentActivityFilters($user);

        $activity = StudentActivity::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('activity.academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->findOrFail($id);

        $oldData = $activity->toArray();

        $activity->delete();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_student_activity',
            studentId: $activity->student_id,
            userId: $user->id,
            note: 'Student activity deleted from destroy method of student activity controller'
        );

        return ApiResponseService::success(null, 'Student Activity deleted successfully');
    }

    private function getStudentActivityFilters(User $user): array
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
