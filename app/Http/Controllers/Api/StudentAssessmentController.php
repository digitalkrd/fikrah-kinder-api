<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Models\StudentAssessment;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class StudentAssessmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $locale = app()->getLocale();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentAssessmentFilters($user);

        $assessments = StudentAssessment::query()
            ->with([
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'student:id,full_name',
                'addedBy:id,name',
                'assessmentDetails.subject:id,name'
            ])
            ->when($search, function ($query) use ($search, $locale) {
                $query->where('id', 'like', "%$search%")
                    ->orWhereHas('student', fn($q) => $q->whereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]));
                //->orWhereHas('assessmentDetails.subject', fn($q3) => $q3->where('name', 'like', "%$search%"));
            })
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
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('semester_id', $filters['semester_id']);
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($assessments, 'Student Assessments fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
            'student_id' => 'required|exists:students,id',
            'date' => 'required|date',
            'assessments' => 'required|array|min:1',
            'assessments.*.subject_id' => 'required|exists:subjects,id',
            'assessments.*.status' => 'required|string|max:255',
            'assessments.*.note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);
        $student = Student::query()
            ->select('id', 'current_school_class_id', 'current_section_id')
            ->where('id', $data['student_id'])
            ->first();

        // $academicContext = AcademicContext::create([
        //     'school_id' => $department->school_id,
        //     'academic_year_id' => $department->academic_year_id,
        //     'semester_id' => $data['semester_id'],
        //     'department_id' => $data['department_id'],
        //     'school_class_id' => $student->current_school_class_id,
        //     'section_id' => $student->current_section_id,
        // ]);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $data['department_id'])
            ->where('semester_id', $data['semester_id'])
            ->where('school_class_id', $student->current_school_class_id)
            ->where('section_id', $student->current_section_id)
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], 'you haven`t setup the academic structure yet.', 400);
        }

        $userId = $request->user()->id;

        // $studentAssessment = StudentAssessment::create([
        //     'academic_context_id' => $academicContext->id,
        //     'student_id' => $data['student_id'],
        //     'date' => $data['date'],
        //     'added_by' => $userId,
        // ]);

        // foreach ($data['assessments'] as $assessment) {
        //     $studentAssessment->assessmentDetails()->create([
        //         'subject_id' => $assessment['subject_id'],
        //         'status' => $assessment['status'],
        //         'note' => $assessment['note'] ?? null,
        //     ]);
        // }

        $studentAssessment = StudentAssessment::where('academic_context_id', $academicContext->id)
            ->where('student_id', $data['student_id'])
            ->where('date', $data['date'])
            ->first();

        if ($studentAssessment) {
            return ApiResponseService::error([], 'You already added student assessment for this student', 400);
        }

        $studentAssessment = StudentAssessment::create([
            'academic_context_id' => $academicContext->id,
            'student_id' => $data['student_id'],
            'date' => $data['date'],
            'added_by' => $userId,
        ]);

        foreach ($data['assessments'] as $assessment) {
            $exists = $studentAssessment->assessmentDetails()
                ->where('subject_id', $assessment['subject_id'])
                ->exists();

            if (!$exists) {
                $studentAssessment->assessmentDetails()->create([
                    'subject_id' => $assessment['subject_id'],
                    'status' => $assessment['status'],
                    'note' => $assessment['note'] ?? null,
                ]);
            }
        }

        return ApiResponseService::success($studentAssessment->load('assessmentDetails.subject:id,name'), 'Student assessments submitted successfully');
    }



    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentAssessmentFilters($user);

        $assessment = StudentAssessment::query()
            ->with([
                'academicContext.academicYear:id,title',
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'student:id,full_name',
                'addedBy:id,name',
                'assessmentDetails.subject:id,name'
            ])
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
            ->findOrFail($id);

        return ApiResponseService::success($assessment, 'Assessment retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentAssessmentFilters($user);

        $validator = Validator::make($request->all(), [
            // 'semester_id' => 'required|exists:semesters,id',
            // 'department_id' => 'required|exists:departments,id',
            'student_id' => 'required|exists:students,id',
            'date' => 'required|date',
            'assessments' => 'required|array|min:1',
            'assessments.*.subject_id' => 'required|exists:subjects,id',
            'assessments.*.status' => 'required|string|max:255',
            'assessments.*.note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        // $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);
        // $student = Student::query()
        //     ->select('id', 'current_school_class_id', 'current_section_id')
        //     ->where('id', $data['student_id'])
        //     ->first();
        $userId = $request->user()->id;

        // Find the existing student assessment basic data
        $studentAssessment = StudentAssessment::query()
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
            ->findOrFail($id);

        // Update basic fields
        $studentAssessment->update([
            'student_id' => $data['student_id'],
            'date' => $data['date'],
            'added_by' => $userId,
        ]);

        // AcademicContext::query()
        //     ->where('id', $studentAssessment->academic_context_id)
        //     ->update([
        //         'school_id' => $department->school_id,
        //         'academic_year_id' => $department->academic_year_id,
        //         'semester_id' => $data['semester_id'],
        //         'department_id' => $data['department_id'],
        //         'school_class_id' => $student->current_school_class_id,
        //         'section_id' => $student->current_section_id,
        //     ]);

        $subjectIdsInRequest = collect($data['assessments'])->pluck('subject_id')->toArray();

        // Delete assessment details not in the current request
        $studentAssessment->assessmentDetails()
            ->whereNotIn('subject_id', $subjectIdsInRequest)
            ->delete();

        // Update or create assessment details
        foreach ($data['assessments'] as $assessment) {
            $studentAssessment->assessmentDetails()->updateOrCreate(
                ['subject_id' => $assessment['subject_id']],
                [
                    'status' => $assessment['status'],
                    'note' => $assessment['note'] ?? null,
                ]
            );
        }

        return ApiResponseService::success($studentAssessment->load('assessmentDetails.subject:id,name'), 'Student assessments updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getStudentAssessmentFilters($user);

        $assessment = StudentAssessment::query()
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
            ->findOrFail($id);

        $assessment->assessmentDetails()->delete();

        $assessment->delete();

        return ApiResponseService::success(null, 'Assessment deleted successfully');
    }

    private function getStudentAssessmentFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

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
