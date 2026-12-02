<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Models\Department;
use Illuminate\Support\Arr;
use App\Models\Notification;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $filters = $request->validate(['academic_year_id' => 'nullable|integer|exists:academic_years,id']);

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        $isStudent = UtilityHelper::isStudent($user);
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $notifications = Notification::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', true, (array) $schoolId))
            ->with(['addedBy:id,name', 'academicContext:id,school_id,department_id'])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('id', 'like', "%$search%")
                        ->orWhere('title->en', 'like', "%$search%")
                        ->orWhere('title->ar', 'like', "%$search%")
                        ->orWhere('title->ckb', 'like', "%$search%");
                });
            })
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $q->where(function ($sub) use ($departmentId) {
                            $sub->where('department_id', $departmentId)->orWhereNull('department_id');
                        })->where('school_id', $schoolId);
                    } else {
                        $q->where(function ($sub) use ($departmentId) {
                            $sub->whereIn('department_id', $departmentId)->orWhereNull('department_id');
                        })->whereIn('school_id', $schoolId);
                    }
                });
            })
            ->when($isStudent, fn($q) => $q->where('is_for_staff', 0))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($notifications, 'Notifications fetched successfully');
    }

    public function getNotificationList(Request $request)
    {
        $filters = $request->validate(['academic_year_id' => 'nullable|integer|exists:academic_years,id']);

        $user = $request->user();
        $isStudent = UtilityHelper::isStudent($user);
        $isTeacher = UtilityHelper::isTeacher($user);

        if ($isStudent) {
            $schoolId = (int) $user->student?->school_id;
            $departmentId = (int) $user->student?->department_id;
            $classSubjects = $user->student?->classSubjects()
                ->whereHas('academicContext', fn ($context) => AcademicYearScope::context($context, $filters['academic_year_id'] ?? null))
                ->with('academicContext')->get();
            $studentId = (int) $user->student?->id;
            $schoolClassId = (int) $user->student?->current_school_class_id;
            $sectionId = (int) $user->student?->current_section_id;
        } else {
            [$departmentId, $schoolId] = UtilityHelper::staffScope($user);
            $classSubjects = $user->staff?->classSubjects()
                ->whereHas('academicContext', fn ($context) => AcademicYearScope::context($context, $filters['academic_year_id'] ?? null))
                ->with('academicContext')->get();
            $studentId = null;
            $schoolClassId = $classSubjects?->pluck('academicContext.school_class_id')->filter()->unique()->toArray() ?? [];
            $sectionId = $classSubjects?->pluck('academicContext.section_id')->filter()->unique()->toArray() ?? [];
        }

        $subjectIds = $classSubjects?->pluck('academicContext.subject_id')->filter()->unique()->toArray() ?? [];

        $allNotifications = Notification::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', true, (array) $schoolId))
            ->with(['academicContext', 'addedBy:id,name'])
            ->when($isStudent, fn($q) => $q->where('is_for_staff', 0))
            ->when(!$isStudent, fn($q) => $q->where('is_for_student', 0))
            ->orderByDesc('created_at')
            ->take(20)
            ->get();

        $filtered = $allNotifications
            ->filter(function ($notification) use ($isStudent, $schoolId, $departmentId, $subjectIds, $studentId, $schoolClassId, $sectionId, $isTeacher) {
                $filters = $notification->filter_flags ?? [];
                // If school_id exists, must match
                if (($filters['school'] ?? false) && !is_null($notification->academicContext?->school_id)) {
                    if ($isStudent && $notification->academicContext?->school_id !== $schoolId) {
                        return false;
                    }
                    if (!$isStudent && !in_array($notification->academicContext?->school_id, $schoolId)) {
                        return false;
                    }
                }

                // If department_id exists, must match
                if (($filters['department'] ?? false) && !is_null($notification->academicContext?->department_id)) {
                    if ($isStudent && $notification->academicContext?->department_id !== $departmentId) {
                        return false;
                    }
                    if (!$isStudent && !in_array($notification->academicContext?->department_id, $departmentId)) {
                        return false;
                    }
                }

                if ($isStudent || $isTeacher) {
                    // School class
                    if (($filters['school_class'] ?? false) && !is_null($notification->academicContext?->school_class_id)) {
                        if ($isStudent && $notification->academicContext?->school_class_id !== $schoolClassId) {
                            return false;
                        }
                        if (!$isStudent && !in_array($notification->academicContext?->school_class_id, $schoolClassId)) {
                            return false;
                        }
                    }

                    // Section
                    if (($filters['section'] ?? false) && !is_null($notification->academicContext?->section_id)) {
                        if ($isStudent && $notification->academicContext?->section_id !== $sectionId) {
                            return false;
                        }
                        if (!$isStudent && !in_array($notification->academicContext?->section_id, $sectionId)) {
                            return false;
                        }
                    }

                    // Subject
                    if (($filters['subject'] ?? false) && !is_null($notification->academicContext?->subject_id)) {
                        if (!in_array($notification->academicContext?->subject_id, $subjectIds)) {
                            return false;
                        }
                    }
                }

                // Student-specific
                if (!is_null($notification->student_id)) {
                    if (!$isStudent || $notification->student_id !== $studentId) {
                        return false;
                    }
                }

                // Passed all relevant filters
                return true;
            })
            ->values(); // reset collection indexes
        // Step 2: Get already seen notification IDs for this user
        $seenNotificationIds = DB::table('notification_user')->where('user_id', $user->id)->where('is_seen', true)->pluck('notification_id')->toArray();

        // Step 3: Mark unseen notifications as seen and collect count
        $unseenCount = 0;
        $toMarkAsSeen = [];

        foreach ($filtered as $notification) {
            $notification->is_seen = in_array($notification->id, $seenNotificationIds);

            if (!$notification->is_seen) {
                $unseenCount++;
                $toMarkAsSeen[] = [
                    'notification_id' => $notification->id,
                    'user_id' => $user->id,
                    'is_seen' => true,
                    'added_by' => $request->user()->id,
                ];
            }
        }

        // Step 4: Bulk insert or update the pivot table
        $isOpened = filter_var($request->is_opened, FILTER_VALIDATE_BOOLEAN);
        if (!empty($toMarkAsSeen) && $isOpened) {
            DB::table('notification_user')->upsert(
                $toMarkAsSeen,
                ['notification_id', 'user_id'], // unique key
                ['is_seen'], // fields to update if exists
            );
            // Since user opened the notification list, mark unseen count as 0
            $unseenCount = 0;
        }

        return ApiResponseService::success(
            [
                'notifications' => $filtered,
                'unseen_count' => $unseenCount,
            ],
            'Notifications list fetched successfully',
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|array',
            'title.en' => 'nullable|string',
            'title.ar' => 'nullable|string',
            'title.ckb' => 'required|string',
            'body' => 'nullable|array',
            'body.en' => 'nullable|string',
            'body.ar' => 'nullable|string',
            'body.ckb' => 'nullable|string',
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'nullable|exists:departments,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'section_id' => 'nullable|exists:sections,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'student_id' => 'nullable|exists:students,id',
            'is_for_staff' => 'required|boolean',
            'is_for_student' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $department = null;
        $academicYearId = null;
        if (!empty($data['department_id'])) {
            $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);
            $academicYearId = $department?->academic_year_id;
        }

        $academicContext = AcademicContext::query()
            ->when($data['school_id'] ?? null, fn($q, $value) => $q->where('school_id', $value))
            ->when($academicYearId, fn($q, $value) => $q->where('academic_year_id', $value))
            ->when($data['department_id'] ?? null, fn($q, $value) => $q->where('department_id', $value))
            ->when($data['subject_id'] ?? null, fn($q, $value) => $q->where('subject_id', $value))
            ->when($data['section_id'] ?? null, fn($q, $value) => $q->where('section_id', $value))
            ->when($data['school_class_id'] ?? null, fn($q, $value) => $q->where('school_class_id', $value))
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        $filters = [
            'school' => isset($data['school_id']),
            'department' => isset($data['department_id']),
            'subject' => isset($data['subject_id']),
            'section' => isset($data['section_id']),
            'school_class' => isset($data['school_class_id']),
        ];
        $data['filter_flags'] = $filters;

        $data = Arr::except($data, ['school_id', 'department_id', 'subject_id', 'section_id', 'school_class_id']);
        $data['added_by'] = $request->user()->id;
        $data['academic_context_id'] = $academicContext->id;

        if (empty($data['title']['en'])) {
            $data['title']['en'] = $data['title']['ckb'];
        }
        if (empty($data['title']['ar'])) {
            $data['title']['ar'] = $data['title']['ckb'];
        }




        $notification = Notification::create($data);

        $studentUserIds = [];
        $staffUserIds = [];

        // 👇 Fetch staff if it's for staff OR general
        if (($data['is_for_staff'] || !$data['is_for_staff']) && !$data['is_for_student']) {
            $staffQuery = Staff::query()
                ->excludeSuperAdmin()
                ->with('user')
                ->when(!empty($data['department_id']), fn($q) => $q->whereHas('departments', fn($q2) => $q2->where('departments.id', $data['department_id'])))
                ->when(!empty($data['school_id']), fn($q) => $q->whereHas('schools', fn($q2) => $q2->where('schools.id', $data['school_id'])));

            $staff = $staffQuery->get();
            $staffUserIds = $staff->pluck('user.id')->filter()->unique()->toArray();
        }

        // 👇 Fetch student(s) only if NOT staff-only
        if (($data['is_for_student'] || !$data['is_for_student']) && !$data['is_for_staff']) {
            $studentQuery = Student::query()
                ->with('user')
                ->when(!empty($data['student_id']), fn($q) => $q->where('id', $data['student_id']))
                ->when(empty($data['student_id']), function ($q) use ($data) {
                    $q->when(!empty($data['school_id']), fn($q) => $q->where('school_id', $data['school_id']))
                        ->when(!empty($data['department_id']), fn($q) => $q->where('department_id', $data['department_id']))
                        ->when(!empty($data['school_class_id']), fn($q) => $q->where('current_school_class_id', $data['school_class_id']))
                        ->when(!empty($data['section_id']), fn($q) => $q->where('current_section_id', $data['section_id']));
                });

            $students = $studentQuery->get();
            $studentUserIds = $students->pluck('user.id')->filter()->unique()->toArray();
        }

        // Merge user IDs
        $targetUserIds = array_unique(array_merge($studentUserIds, $staffUserIds));

        // Insert into notification_user
        $inserts = collect($targetUserIds)
            ->map(function ($userId) use ($notification, $request) {
                return [
                    'notification_id' => $notification->id,
                    'user_id' => $userId,
                    'is_seen' => false,
                    'added_by' => $request->user()->id,
                ];
            })
            ->toArray();

        if (!empty($inserts)) {
            DB::table('notification_user')->upsert($inserts, ['notification_id', 'user_id'], ['is_seen']);
        }

        return ApiResponseService::success($notification, 'Notification created successfully');
    }

    /**
     * Display the specified resource.
     */
    /** Notifications of the user's own schools only. */
    private function ownNotifications(Request $request)
    {
        $schoolIds = UtilityHelper::getUserSchoolIds($request->user());

        return Notification::query()->whereHas('academicContext', fn ($context) => $context->whereIn('school_id', $schoolIds));
    }

    public function show(Request $request, string $id)
    {
        $notification = $this->ownNotifications($request)->with(['academicContext.academicYear:id,title', 'academicContext.school:id,name', 'academicContext.department:id,name', 'academicContext.subject:id,name', 'academicContext.schoolClass:id,name', 'academicContext.section:id,name', 'student:id,full_name', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($notification, 'Notification retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $notification = $this->ownNotifications($request)->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => 'required|array',
            'title.en' => 'nullable|string',
            'title.ar' => 'nullable|string',
            'title.ckb' => 'required|string',
            'body' => 'nullable|array',
            'body.en' => 'nullable|string',
            'body.ar' => 'nullable|string',
            'body.ckb' => 'nullable|string',
            'is_for_staff' => 'required|boolean',
            'is_for_student' => 'required|boolean',
            // 'school_id' => 'nullable|exists:schools,id',
            // 'department_id' => 'nullable|exists:departments,id',
            // 'subject_id' => 'nullable|exists:subjects,id',
            // 'section_id' => 'nullable|exists:sections,id',
            // 'school_class_id' => 'nullable|exists:school_classes,id',
            //'student_id' => 'nullable|exists:students,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        if (empty($data['title']['en'])) {
            $data['title']['en'] = $data['title']['ckb'];
        }
        if (empty($data['title']['ar'])) {
            $data['title']['ar'] = $data['title']['ckb'];
        }

        //$department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // AcademicContext::query()
        //     ->where('id', $notification->academic_context_id)
        //     ->update([
        //         'school_id' => $data['school_id'] ?? null,
        //         'academic_year_id' => $department?->academic_year_id,
        //         'department_id' => $data['department_id'] ?? null,
        //         'subject_id' => $data['subject_id'] ?? null,
        //         'section_id' => $data['section_id'] ?? null,
        //         'school_class_id' => $data['school_class_id'] ?? null,
        //     ]);

        //$data = Arr::except($data, ['school_id', 'department_id', 'subject_id', 'section_id', 'school_class_id']);
        $data['added_by'] = $request->user()->id;

        $notification->update($data);

        return ApiResponseService::success($notification->fresh(), 'Notification updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $notification = $this->ownNotifications($request)->findOrFail($id);
        $notification->delete();

        return ApiResponseService::success(null, 'Notification deleted successfully');
    }
}
