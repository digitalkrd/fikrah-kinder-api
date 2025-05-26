<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Student;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Services\StudentService;
use Illuminate\Validation\Rule;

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

        $students = Student::query()
            ->with(['user:id,name,email,phone_number', 'guardian:id,full_name,job,kinship', 'schoolClass:id,name', 'section:id,name', 'department:id,name', 'addedBy:id,name'])
            ->when($search, function ($q) use ($search) {
                $q->where('id', 'like', "%$search%")
                    ->orWhere('student_code', 'like', "%$search%")
                    ->orWhere('full_name_as_passport', 'like', "%$search%");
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
        $validator = Validator::make($request->all(), [
            // User
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone_number' => 'required|string|max:20|unique:users,phone_number',
            'password' => 'required|string|min:6',

            // Student fields
            'full_name_as_passport' => 'required|string|max:255',
            'record_page_number' => 'required|string|max:100',
            'student_code' => 'required|string|max:100|unique:students,student_code',
            'department_id' => 'required|exists:departments,id',
            'current_school_class_id' => 'required|exists:school_classes,id',
            'current_section_id' => 'required|exists:sections,id',
            'shift_id' => 'required|exists:shifts,id',
            'birth_date' => 'required|date|before:today',
            'religion_id' => 'required|exists:religions,id',
            'gender' => 'required|in:male,female,other',
            'blood_group' => 'required|string|max:5',
            'admission_date' => 'required|date',
            'guardian_id' => 'required|exists:guardians,id',
            'birth_place' => 'required|string|max:255',
            'nationality' => 'required|string|max:100',
            'address' => 'required|string|max:500',
            'status_id' => 'required|exists:statuses,id',
            'national_card_number' => 'nullable|string|max:100',
            'average_mark' => 'nullable|numeric|min:0|max:100',
            'parwarda_student_code' => 'nullable|string|max:100',
            'full_name_as_local_id' => 'required|string|max:255',
            'mother_full_name' => 'nullable|string|max:255',
            'uniform_size' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'],
            'password' => Hash::make($data['password']),
        ]);

        $data = Arr::except($data, ['name', 'email', 'phone_number', 'password']);
        $data['user_id'] = $user->id;
        $data['added_by'] = $request->user()->id;

        $student = Student::create($data);

        return ApiResponseService::success($student, 'Student created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $student = Student::with([
            'user:id,name,email,phone_number',
            'guardian:id,full_name,job,kinship',
            'schoolClass:id,name',
            'section:id,name',
            'department:id,name',
            'addedBy:id,name',
            'classSubjects.schoolClass:id,name',
            'classSubjects.subject:id,name',
        ])->findOrFail($id);
        return ApiResponseService::success($student, 'Student retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $student = Student::findOrFail($id);
        $user = $student->user;

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone_number' => ['required', 'string', 'max:20', Rule::unique('users', 'phone_number')->ignore($user->id)],
            'password' => 'nullable|string|min:6',

            'full_name_as_passport' => 'required|string|max:255',
            'record_page_number' => 'required|string|max:100',
            'student_code' => ['required', 'string', Rule::unique('students', 'student_code')->ignore($student->id)],
            'department_id' => 'required|exists:departments,id',
            'current_school_class_id' => 'required|exists:school_classes,id',
            'current_section_id' => 'required|exists:sections,id',
            'shift_id' => 'required|exists:shifts,id',
            'birth_date' => 'required|date|before:today',
            'religion_id' => 'required|exists:religions,id',
            'gender' => 'required|in:male,female,other',
            'blood_group' => 'required|string|max:5',
            'admission_date' => 'required|date',
            'guardian_id' => 'required|exists:guardians,id',
            'birth_place' => 'required|string|max:255',
            'nationality' => 'required|string|max:100',
            'address' => 'required|string|max:500',
            'status_id' => 'required|exists:statuses,id',
            'national_card_number' => 'nullable|string|max:100',
            'average_mark' => 'nullable|numeric|min:0|max:100',
            'parwarda_student_code' => 'nullable|string|max:100',
            'full_name_as_local_id' => 'required|string|max:255',
            'mother_full_name' => 'nullable|string|max:255',
            'uniform_size' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $userData = Arr::only($data, ['name', 'email', 'phone_number']);
        if (!empty($data['password'])) {
            $userData['password'] = Hash::make($data['password']);
        }

        $user->update($userData);

        $studentData = Arr::except($data, ['name', 'email', 'phone_number', 'password']);
        $student->update($studentData);

        return ApiResponseService::success($student->fresh(), 'Student updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $student = Student::with('user')->findOrFail($id);
        $user = $student->user;

        $student->delete();

        if ($user) {
            $user->delete();
        }

        return ApiResponseService::success(null, 'Student deleted successfully');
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
}
