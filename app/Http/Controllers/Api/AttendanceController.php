<?php

namespace App\Http\Controllers\Api;

use App\Models\Student;
use App\Enums\StatusEnum;
use App\Models\Attendance;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Models\AcademicContext;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class AttendanceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $students = Student::query()
            ->select(
                'id',
                'full_name',
                'student_code',
                'current_school_class_id',
                'current_section_id'
            )
            ->where('current_school_class_id', $data['school_class_id'])
            ->where('current_section_id', $data['section_id'])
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
            'students' => 'required|array',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.is_present' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        $academicContext = AcademicContext::create([
            'semester_id' => $data['semester_id'],
            'department_id' => $data['department_id'],
            'school_id' => $department->school_id,
            'academic_year_id' => $department->academic_year_id,
            'subject_id' => $data['subject_id'],
            'section_id' => $data['section_id'],
            'school_class_id' => $data['school_class_id'],
        ]);

        $records = collect($data['students'])->map(function ($item) use ($data, $request, $academicContext) {
            return [
                'student_id' => $item['student_id'],
                'academic_context_id' => $academicContext->id,
                'status_id' => $item['is_present'] ? StatusEnum::PRESENT : StatusEnum::ABSENT,
                'date' => $data['date'],
                'added_by' => $request->user()->id,
            ];
        })->toArray();

        Attendance::insert($records);

        return ApiResponseService::success(null, 'Attendance successfully saved');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $attendance = Attendance::with([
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
        ])->findOrFail($id);

        return ApiResponseService::success($attendance, 'Attendance retrieved successfully');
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
    //         return ApiResponseService::validation($validator->errors(), 'Validation failed');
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
        $attendance = Attendance::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'is_present' => 'required|boolean',
            'date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $validated = $validator->validated();

        // Convert is_present to status_id
        $validated['status_id'] = $validated['is_present']
            ? StatusEnum::PRESENT
            : StatusEnum::ABSENT;

        unset($validated['is_present']);

        $attendance->update($validated);

        return ApiResponseService::success($attendance->fresh(), 'Attendance updated successfully');
    }



    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $attendance = Attendance::findOrFail($id);
        $attendance->delete();

        return ApiResponseService::success(null, 'Attendance deleted successfully');
    }
}
