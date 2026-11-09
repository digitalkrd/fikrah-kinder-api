<?php

namespace App\Http\Controllers\Api;

use App\Models\Student;
use Illuminate\Http\Request;
use App\Services\StudentService;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StudentResultController extends Controller
{

    public function index(Request $request, StudentService $studentService)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'nullable|array',
            'student_ids.*' => 'required|integer|exists:students,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'department_id' => 'required|exists:departments,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $filteredStudentIds = $filters['student_ids'] ?? null;
        $department = Department::findOrFail($filters['department_id']);
        $filters['academic_year_id'] = $filters['academic_year_id'] ?? $department->academic_year_id;

        $students = Student::query()
            ->whereHas('classSubjects.academicContext', fn ($query) => $query
                ->where('school_id', $department->school_id)
                ->where('academic_year_id', $filters['academic_year_id'])
                ->where('department_id', $filters['department_id'])
                ->where('school_class_id', $filters['school_class_id'])
                ->where('section_id', $filters['section_id']))
            ->where('school_id', $department->school_id)
            ->when(!empty($filteredStudentIds), fn($q) => $q->whereIn('id', $filteredStudentIds))
            ->select('id', 'full_name')
            ->orderBy('full_name->ckb', 'asc')
            ->get();

        $results = [];

        foreach ($students as $student) {
            $calculatedResults = $studentService->calculateStudentSubjectsMark($student->id, $filters);

            $allSubjectsPassed = collect($calculatedResults['subjects'] ?? [])->every(function ($subject) {
                return $subject['status'] === 'Passed';
            });

            $results[] = [
                'student' => [
                    'id' => $student->id,
                    'full_name' => $student->full_name,
                    'is_passed' => $allSubjectsPassed,
                ],
                'results' => $calculatedResults,
            ];
        }

        return ApiResponseService::success($results, 'Student results fetched successfully.');
    }


    public function show(Request $request, int $studentId, StudentService $studentService)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $user = $request->user();
        $calculatedResults = $studentService->calculateStudentSubjectsMark($studentId, $filters);

        // Filter the subjects: only keep those where activity_details is NOT empty
        $filteredSubjects = collect($calculatedResults['subjects'] ?? [])
            ->filter(function ($subject) {
                return count($subject['activity_details']) > 0;
            })
            ->values() // Reset array keys to 0, 1, 2...
            ->all();

        // Update the original array with filtered subjects
        $calculatedResults['subjects'] = $filteredSubjects;

        // Check passing status based on the NEW filtered list
        $allSubjectsPassed = collect($filteredSubjects)->every(function ($subject) {
            return $subject['status'] === 'Passed';
        });
        // $allSubjectsPassed = collect($calculatedResults['subjects'] ?? [])->every(function ($subject) {
        //     return $subject['status'] === 'Passed';
        // });

        return ApiResponseService::success([
            'results' => $calculatedResults,
            'is_passed' => $allSubjectsPassed,
        ], 'Student Results fetched successfully.');
    }
}
