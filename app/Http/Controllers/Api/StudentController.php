<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Models\Student;
use App\Models\Attachment;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\StudentService;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Validators\StudentValidator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class StudentController extends Controller
{

    public function __construct(protected StudentService $studentService) {}
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $locale = app()->getLocale();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentFilters($user);

        $students = Student::query()
            ->with([
                'user:id,name,email,phone_number,role_id',
                'guardian:id,full_name,job,kinship',
                'schoolClass:id,name',
                'section:id,name',
                'school:id,name',
                'department:id,name',
                'addedBy:id,name',
            ])
            ->when($search, function ($q) use ($search, $locale) {
                $q->where('id', 'like', "%$search%")
                    ->orWhere('student_code', 'like', "%$search%")
                    ->orWhereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]);
            })
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($students, 'Students fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), StudentValidator::storeStudentRules());

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'],
            'role_id' => RoleEnum::STUDENT->value,
            'password' => Hash::make($data['password']),
        ]);

        $attachments = $data['attachments'] ?? [];

        $data = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'attachments']);
        $data['user_id'] = $user->id;
        $data['added_by'] = $request->user()->id;

        $student = Student::create($data);

        $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
            $attachments,
            'students/attachments',
            $request->user()->id,
            'App\Models\Student',
            $student->id,
        );

        return ApiResponseService::success([
            'student' => $student,
            'attachments' => $uploadedAttachments,
        ], 'Student created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentFilters($user);

        $student = Student::query()
            ->with([
                'user:id,name,email,phone_number,role_id',
                'guardian:id,full_name,job,kinship',
                'schoolClass:id,name',
                'section:id,name',
                'school:id,name',
                'department:id,name',
                'addedBy:id,name',
                'status:id,name',
                'classSubjects.academicContext.schoolClass:id,name',
                'classSubjects.academicContext.section:id,name',
                'classSubjects.academicContext.subject:id,name',
                'classSubjects.academicContext.school:id,name',
                'classSubjects.academicContext.academicYear:id,title',
                'classSubjects.academicContext.department:id,name',
                'attachments',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);
        return ApiResponseService::success($student, 'Student retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentFilters($user);

        $student = Student::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $user = $student->user;

        $validator = Validator::make($request->all(), StudentValidator::updateStudentRules($user, $student));

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['role_id'] = RoleEnum::STUDENT->value;

        $userData = Arr::only($data, ['name', 'email', 'phone_number', 'role_id']);
        if (!empty($data['password'])) {
            $userData['password'] = Hash::make($data['password']);
        }

        $user->update($userData);

        $attachments = $data['attachments'] ?? [];
        $existingFiles = $student?->attachments->pluck('file_path')->toArray();

        $studentData = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'attachments']);
        $student->update($studentData);

        $uploadedAttachments = [];

        if (!empty($attachments)) {
            $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                $attachments,
                'students/attachments',
                $request->user()->id,
                'App\Models\Student',
                $student->id,
                $existingFiles
            );
        }

        return ApiResponseService::success([
            'student' => $student->fresh(),
            'attachments' => $uploadedAttachments,
        ], 'Student updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentFilters($user);

        $student = Student::query()
            ->with('user')
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $user = $student->user;

        $student->delete();

        if ($user) {
            $user->delete();
        }

        return ApiResponseService::success(null, 'Student deleted successfully');
    }

    public function assignClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'students' => 'required|array|min:1',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.school_class_id' => 'required|exists:school_classes,id',
            'students.*.section_id' => 'required|exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $filters = [
            //'semester_id' => $data['semester_id'],
        ];

        $this->studentService->assignStudentsToClasses(
            $data['students'],
            $filters,
            $request->user()->id
        );

        return ApiResponseService::success([], 'Students assigned to class successfully.');
    }

    public function assignSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'required|exists:semesters,id',
            'students' => 'required|array|min:1',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.subject_ids' => 'required|array|min:1',
            'students.*.subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $filters = [
            'semester_id' => $data['semester_id'],
        ];

        $this->studentService->assignStudentsToSubjects(
            $data['students'],
            $filters,
            $request->user()->id
        );

        return ApiResponseService::success([], 'Students assigned to subjects successfully.');
    }


    public function assignToClass(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'school_class_id' => 'required|exists:school_classes,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->studentService->assignStudentsToClasses(
            $data['student_ids'],
            $data['school_class_id'],
            $request->user()->id
        );

        return ApiResponseService::success([], 'Students assigned to class successfully.');
    }

    public function assignToSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'subject_ids' => 'required|array|min:1',
            'subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->studentService->assignStudentsToSubjects(
            $data['student_ids'],
            $data['subject_ids'],
            $request->user()->id
        );

        return ApiResponseService::success([], 'Subjects assigned to students successfully.');
    }

    public function removeClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'school_class_ids' => 'required|array|min:1',
            'school_class_ids.*' => 'exists:school_classes,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->studentService->removeClassesFromStudents(
            $data['student_ids'],
            $data['school_class_ids']
        );

        return ApiResponseService::success([], 'Classes removed from students successfully.');
    }

    public function removeSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'subject_ids' => 'required|array|min:1',
            'subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $this->studentService->removeSubjectsFromStudents(
            $data['student_ids'],
            $data['subject_ids']
        );

        return ApiResponseService::success([], 'Subjects removed from students successfully.');
    }

    private function getStudentFilters(User $user): array
    {
        $isStudent = $user->role_id === RoleEnum::STUDENT->value;

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else if ($user->role_id !== RoleEnum::ADMIN->value) {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        } else {
            $isStudent = false;
            $departmentId = false;
            $schoolId = false;
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
