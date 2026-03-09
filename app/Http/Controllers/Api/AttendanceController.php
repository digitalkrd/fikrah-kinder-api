<?php

namespace App\Http\Controllers\Api;

use Carbon\Carbon;
use App\Models\Student;
use App\Models\Subject;
use App\Enums\StatusEnum;
use App\Models\Attendance;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Enums\SubjectTypeEnum;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Services\ActionLogService;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Pagination\LengthAwarePaginator;

class AttendanceController extends Controller
{
    public function __construct(
        protected ActionLogService $actionLogService
    ) {}
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'department_id' => 'required|exists:departments,id',
            'semester_id' => 'required|exists:semesters,id',
            'subject_id' => 'required|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $search = $request->get('search');
        $locale = app()->getLocale();
        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')
            ->find($data['department_id']);

        // Define the academicContext filter closure to DRY
        $academicContextFilter = function ($query) use ($data, $department) {
            $query->where('semester_id', $data['semester_id'])
                ->where('subject_id', $data['subject_id'])
                ->where('department_id', $data['department_id'])
                ->where('school_id', $department->school_id)
                ->where('academic_year_id', $department->academic_year_id);
        };

        $students = Student::query()
            ->select(
                'id',
                'user_id',
                'full_name',
                'student_code',
                'current_school_class_id',
                'current_section_id',
                'department_id',
                'school_id',
                'gender',
                'status_id'
            )
            ->with([
                'user:id,name,email,phone_number,role_id',
                // 'guardian:id,full_name,job,kinship',
                'schoolClass:id,name',
                'section:id,name',
                'school:id,name',
                'department:id,name',
                'status:id,name',
            ])
            ->when($search, function ($q) use ($search, $locale) {
                $q->where(function ($inner) use ($search, $locale) {
                    $inner->where('id', 'like', "%$search%")
                        ->orWhere('student_code', 'like', "%$search%")
                        //->orWhereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]);
                        //->orWhereRaw("full_name::text ILIKE ?", ["%$search%"]);
                        ->orWhereRaw("
                            LOWER(full_name->>'en') ILIKE LOWER(?)
                            OR LOWER(full_name->>'ar') ILIKE LOWER(?)
                            OR LOWER(full_name->>'ckb') ILIKE LOWER(?)
                        ", ["%$search%", "%$search%", "%$search%"]);
                });
            })
            ->where('status_id', StatusEnum::ACTIVE->value)
            ->where('current_school_class_id', $data['school_class_id'])
            ->where('current_section_id', $data['section_id'])
            ->whereHas('classSubjects.academicContext', $academicContextFilter)
            // ->with([
            //     'classSubjects' => function ($q) use ($academicContextFilter) {
            //         $q->whereHas('academicContext', $academicContextFilter)
            //             ->with(['academicContext' => $academicContextFilter]);
            //     }
            // ])
            ->orderBy('full_name->ckb', 'asc')
            ->get()
            ->map(function ($student) {
                $student->is_present = true;
                return $student;
            });

        return ApiResponseService::success($students, 'Student attendance list fetched successfully.');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
            'subject_id' => 'required|exists:subjects,id',
            'section_id' => 'required|exists:sections,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'date' => 'required|date',
            'subject_type' => 'required|integer',
            'students' => 'required|array',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.is_present' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $subject = Subject::where('id', $data['subject_id'])->first();

        if ($subject && !$subject->theory && $data['subject_type'] === SubjectTypeEnum::THEORY->value) {
            return ApiResponseService::validation([
                'subject_type' => ['the selected subject doesn`t have thoery']
            ], __('trans.validation_failed'));
        }

        if ($subject && !$subject->practical && $data['subject_type'] === SubjectTypeEnum::PRACTICAL->value) {
            return ApiResponseService::validation([
                'subject_type' => ['the selected subject doesn`t have practical']
            ], __('trans.validation_failed'));
        }

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // $academicContext = AcademicContext::create([
        //     'semester_id' => $data['semester_id'],
        //     'department_id' => $data['department_id'],
        //     'school_id' => $department->school_id,
        //     'academic_year_id' => $department->academic_year_id,
        //     'subject_id' => $data['subject_id'],
        //     'section_id' => $data['section_id'],
        //     'school_class_id' => $data['school_class_id'],
        // ]);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $data['department_id'])
            ->where('semester_id', $data['semester_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('section_id', $data['section_id'])
            ->where('school_class_id', $data['school_class_id'])
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        // $existingAttendances = Attendance::where('academic_context_id', $academicContext->id)
        //     ->whereDate('date', $data['date'])
        //     ->where('subject_type', $data['subject_type'])
        //     ->pluck('student_id')
        //     ->toArray();

        $records = collect($data['students'])
            //->reject(fn($item) => in_array($item['student_id'], $existingAttendances))
            ->map(function ($item) use ($data, $request, $academicContext) {
                return [
                    'student_id' => $item['student_id'],
                    'academic_context_id' => $academicContext->id,
                    'subject_type' => $data['subject_type'],
                    'status_id' => $item['is_present'] ? StatusEnum::PRESENT : StatusEnum::ABSENT,
                    'date' => $data['date'],
                    'added_by' => $request->user()->id,
                ];
            })
            ->values()
            ->toArray();

        if (empty($records)) {
            return ApiResponseService::error([], __('trans.attendance_already_taken'), 400);
        }

        Attendance::insert($records);

        return ApiResponseService::success(null, 'Attendance successfully saved');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $attendance = Attendance::query()
            ->with([
                'student:id,full_name',
                'academicContext.academicYear:id,title',
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'status:id,name',
                'addedBy:id,name'
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('date', 'like', "%$search%");
                })
            )
            ->where('student_id', $id)
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($attendance, 'Attendance retrieved successfully');
    }

    public function getAttendanceReport(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $validator = Validator::make($request->all(), [
            'student_id' => 'nullable|exists:students,id',
            'status_id' => 'nullable|exists:statuses,id',
            'year' => 'required|integer',
            'month' => 'required|integer|min:1|max:12',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'department_id' => 'nullable|exists:departments,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'school_id' => 'nullable|exists:schools,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'subject_type' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $year = $data['year'];
        $month = $data['month'];

        $startDate = Carbon::create($year, $month)->startOfMonth()->toDateString();
        $endDate = Carbon::create($year, $month)->endOfMonth()->toDateString();


        $attendanceQuery = Attendance::query()
            ->with([
                'student:id,full_name',
                'academicContext.academicYear:id,title',
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'status:id,name',
                'addedBy:id,name'
            ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('date', 'like', "%$search%");
                });
            })
            ->when($data['student_id'] ?? null, fn($q, $studentId) => $q->where('student_id', $studentId))
            ->when($data['subject_type'] ?? null, fn($q, $subjectType) => $q->where('subject_type', $subjectType))
            ->when($data['status_id'] ?? null, fn($q, $statusId) => $q->where('status_id', $statusId))
            ->whereBetween('date', [$startDate, $endDate])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $data) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId, $data) {
                    if ($isStudent) {
                        $q->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $q->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                    $q->when($data['school_class_id'] ?? null, fn($q, $v) => $q->where('school_class_id', $v))
                        ->when($data['section_id'] ?? null, fn($q, $v) => $q->where('section_id', $v))
                        ->when($data['department_id'] ?? null, fn($q, $v) => $q->where('department_id', $v))
                        ->when($data['semester_id'] ?? null, fn($q, $v) => $q->where('semester_id', $v))
                        ->when($data['subject_id'] ?? null, fn($q, $v) => $q->where('subject_id', $v));
                    // ->when($data['school_id'] ?? null, fn($q, $v) => $q->where('school_id', $v))
                    // ->when($data['academic_year_id'] ?? null, fn($q, $v) => $q->where('academic_year_id', $v));
                });
            })
            // ->when(
            //     collect($data)->only([
            //         'school_class_id',
            //         'section_id',
            //         'department_id',
            //         'semester_id',
            //         'subject_id',
            //         'school_id',
            //         'academic_year_id'
            //     ])->filter()->isNotEmpty(),
            //     function ($query) use ($data) {
            //         $query->whereHas('academicContext', function ($q) use ($data) {
            //             $q->when($data['school_class_id'] ?? null, fn($q, $val) => $q->where('school_class_id', $val))
            //                 ->when($data['section_id'] ?? null, fn($q, $val) => $q->where('section_id', $val))
            //                 ->when($data['department_id'] ?? null, fn($q, $val) => $q->where('department_id', $val))
            //                 ->when($data['semester_id'] ?? null, fn($q, $val) => $q->where('semester_id', $val))
            //                 ->when($data['subject_id'] ?? null, fn($q, $val) => $q->where('subject_id', $val))
            //                 ->when($data['school_id'] ?? null, fn($q, $val) => $q->where('school_id', $val))
            //                 ->when($data['academic_year_id'] ?? null, fn($q, $val) => $q->where('academic_year_id', $val));
            //         });
            //     }
            // )
            ->orderByDesc('created_at')
            ->get();

        $grouped = $attendanceQuery->groupBy('student_id');

        // ✅ Step 3: Build daily map per student
        $daysInMonth = Carbon::create($year, $month)->daysInMonth;
        $dates = collect(range(1, $daysInMonth))->map(fn($d) => Carbon::create($year, $month, $d)->toDateString());

        $result = $grouped->map(function ($records, $studentId) use ($dates) {
            $first = $records->first();
            $student = $first->student;

            // ✅ Extract academic context and subject type from the first record
            $context = $first->academicContext;
            $academicContext = [
                'id' => $context?->id ? $context->id : null,
                'academic_year' => $context?->academicYear ? [
                    'id' => $context->academicYear->id,
                    'title' => $context->academicYear->title,
                ] : null,
                'school' => $context?->school ? [
                    'id' => $context->school->id,
                    'name' => $context->school->name,
                ] : null,
                'department' => $context?->department ? [
                    'id' => $context->department->id,
                    'name' => $context->department->name,
                ] : null,
                'semester' => $context?->semester ? [
                    'id' => $context->semester->id,
                    'name' => $context->semester->name,
                ] : null,
                'school_class' => $context?->schoolClass ? [
                    'id' => $context->schoolClass->id,
                    'name' => $context->schoolClass->name,
                ] : null,
                'section' => $context?->section ? [
                    'id' => $context->section->id,
                    'name' => $context->section->name,
                ] : null,
                // 'subject' => $context?->subject ? [
                //     'id' => $context->subject->id,
                //     'name' => $context->subject->name,
                // ] : null,
            ];

            // ✅ Build attendance map per date
            // $attendanceMap = [];
            // foreach ($dates as $date) {
            //     $record = $records->firstWhere('date', $date);
            //     $attendanceMap[$date] = $record
            //         ? [
            //             'status_id' => $record->status_id,
            //             'status' => $record->status,
            //         ]
            //         : null;
            // }

            $attendanceMap = [];
            foreach ($dates as $date) {
                // Get all attendance records for this specific student on this specific date
                $dateRecords = $records->where('date', $date);

                if ($dateRecords->isEmpty()) {
                    $attendanceMap[$date] = null;
                } else {
                    // Map each record to include its specific subject and status
                    $attendanceMap[$date] = $dateRecords->map(function ($record) {
                        return [
                            'subject' => $record->academicContext?->subject ? [
                                'id' => $record->academicContext->subject->id,
                                'name' => $record->academicContext->subject->name,
                            ] : null,
                            'status_id' => $record->status_id,
                            'status' => [
                                'id' => $record->status?->id,
                                'name' => $record->status?->name,
                            ],
                        ];
                    })->values(); // Reset keys to ensure a clean JSON array []
                }
            }
            // $presentCount = $records->where('status_id', StatusEnum::PRESENT->value)->count();
            // $absentCount = $records->where('status_id', StatusEnum::ABSENT->value)->count();

            $presentCount = collect($attendanceMap)
                ->flatten(1) // The number passed to flatten() is the depth level of flattening to go deep one level inside attednance map to reach array of objects of subjects
                ->where('status_id', StatusEnum::PRESENT->value)
                ->count();

            $absentCount = collect($attendanceMap)
                ->flatten(1)
                ->where('status_id', StatusEnum::ABSENT->value)
                ->count();
            return [
                'student' => [
                    'id' => $studentId,
                    'full_name' => $student?->full_name,
                ],
                'subject_type' => $first->subject_type,
                'academic_context' => $academicContext,
                'attendances' => $attendanceMap,
                'attendance_count' => [
                    'present' => $presentCount,
                    'absent' => $absentCount,
                ],
            ];
        })->values();


        // ✅ Optional pagination (if you expect many students)
        $page = Paginator::resolveCurrentPage(); // 👈 Automatically detects current ?page query

        $paginated = new LengthAwarePaginator(
            $result->forPage($page, $perPage),
            $result->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),    // 👈 full base URL, e.g. https://app-api.fikrah.io/api/attendances/report
                'query' => $request->query(), // 👈 keep other query parameters like filters
            ]
        );

        return ApiResponseService::success($paginated, 'Attendance report retrieved successfully');
    }


    /**
     * Update the specified resource in storage.
     */
    //muti record update at once
    // public function update(Request $request, string $id)
    // {
    //     $validator = Validator::make($request->all(), [
    //         'subject_id' => 'required|exists:subjects,id',
    //         'section_id' => 'required|exists:sections,id',
    //         'school_class_id' => 'required|exists:school_classes,id',
    //         'date' => 'required|date',
    //         'students' => 'required|array',
    //         'students.*.student_id' => 'required|exists:students,id',
    //         'students.*.is_present' => 'required|boolean',
    //     ]);

    //     if ($validator->fails()) {
    //         return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
    //     }

    //     $data = $validator->validated();

    //     foreach ($data['students'] as $student) {
    //         Attendance::updateOrCreate(
    //             [
    //                 'student_id' => $student['student_id'],
    //                 'school_class_id' => $data['school_class_id'],
    //                 'section_id' => $data['section_id'],
    //                 'subject_id' => $data['subject_id'],
    //                 'date' => $data['date'],
    //             ],
    //             [
    //                 'status_id' => $student['is_present'] ? StatusEnum::PRESENT : StatusEnum::ABSENT,
    //             ]
    //         );
    //     }

    //     return ApiResponseService::success(null, 'Attendance updated successfully');
    // }

    //update per student attendance

    public function update(Request $request, string $id)
    {
        $user = $request->user();
        $attendance = Attendance::findOrFail($id);
        $oldData = $attendance->toArray();

        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'is_present' => 'required|boolean',
            'date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $validated = $validator->validated();

        // Convert is_present to status_id
        $validated['status_id'] = $validated['is_present']
            ? StatusEnum::PRESENT
            : StatusEnum::ABSENT;

        unset($validated['is_present']);

        $attendance->update($validated);

        $updatedAttendance = $attendance->fresh();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: $updatedAttendance->toArray(),
            action: 'update_attendance',
            studentId: $validated['student_id'],
            userId: $user->id,
            note: 'Attendance updated in update method from attendance controller'
        );

        return ApiResponseService::success($updatedAttendance, 'Attendance updated successfully');
    }



    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        $attendance = Attendance::findOrFail($id);
        $oldData = $attendance->toArray();

        $attendance->delete();

        $this->actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_attendance',
            studentId: $oldData['student_id'],
            userId: $user->id,
            note: 'Attendance deleted in destroy method from attendance controller'
        );

        return ApiResponseService::success(null, 'Attendance deleted successfully');
    }
}
