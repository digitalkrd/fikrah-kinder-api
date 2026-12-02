<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\Setting;
use App\Models\Student;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Models\StudentFeedback;
use App\Enums\FeedbackAnswerEnum;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Support\Facades\Validator;

class StudentFeedbackController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'staff_id' => 'nullable|exists:staffs,id',
            'subject_id' => 'nullable|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search  = $request->get('search');
        $filters = $validator->validated();
        $user    = $request->user();

        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $query = StudentFeedback::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->selectRaw('MIN(id) as id, student_id, academic_context_id, staff_id')
            //->selectRaw('MIN(id) as id, student_id, MIN(academic_context_id) as academic_context_id, MIN(staff_id) as staff_id')
            ->with([
                'student:id,full_name,student_code',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'academicContext.academicYear:id,title',
                'staff:id,full_name,type'
            ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->whereHas('student', function ($q2) use ($search) {
                        $q2->where('id', 'like', "%$search%")
                            ->orWhere('student_code', 'like', "%$search%")
                            //->orWhereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]);
                            //->orWhereRaw("full_name::text ILIKE ?", ["%$search%"]);
                            ->orWhereRaw("
                            LOWER(full_name->>'en') ILIKE LOWER(?) 
                            OR LOWER(full_name->>'ar') ILIKE LOWER(?) 
                            OR LOWER(full_name->>'ckb') ILIKE LOWER(?)
                            ", ["%$search%", "%$search%", "%$search%"]);
                    });
                });
            })
            ->when($filters['staff_id'] ?? null, function ($q, $staffId) {
                $q->where('staff_id', $staffId);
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
            ->when($filters['department_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('department_id', $val));
            })
            ->when($filters['school_class_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('school_class_id', $val));
            })
            ->when($filters['section_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('section_id', $val));
            })
            ->when($filters['academic_year_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('academic_year_id', $val));
            })
            ->when($filters['subject_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('subject_id', $val));
            })
            ->groupBy('student_id', 'academic_context_id', 'staff_id');
        //->groupBy('student_id');

        $studentFeedbacks = $query->paginate($perPage);

        return ApiResponseService::success($studentFeedbacks, 'Student feedbacks fetched successfully');
    }


    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'staff_id' => 'required|exists:staffs,id',
            'semester_id' => 'required|exists:semesters,id',
            'subject_id' => 'required|exists:subjects,id',
            'feedback' => 'required|array|min:1', // multiple feedback entries
            'feedback.*.feedback_question_id' => 'required|exists:feedback_questions,id',
            'feedback.*.feedback_answer' => ['required', new Enum(FeedbackAnswerEnum::class)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }
        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);
        $isStudentFeedbackEnabled = (int) Setting::where('key', 'is_student_feedback_enabled')->where('school_id', $schoolId)->value('value');

        if (!$isStudentFeedbackEnabled) {
            return ApiResponseService::error([], 'Student Feedback is not activated.', 400);
        }

        $data = $validator->validated();

        // A student can only answer for themselves.
        if (UtilityHelper::isStudent($user) && (int) $data['student_id'] !== (int) $user->student?->id) {
            return ApiResponseService::error(null, 'Unauthorized', 403);
        }

        $student = Student::where('id', $data['student_id'])->first();

        $department = Department::select('school_id', 'academic_year_id')->find($student->department_id);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $student->department_id)
            ->where('semester_id', $data['semester_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('school_class_id', $student->current_school_class_id)
            ->where('section_id', $student->current_section_id)
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        //$data = Arr::except($data, ['semester_id', 'subject_id']);
        //$data['academic_context_id'] = $academicContext->id;
        $feedbackData = [];
        foreach ($data['feedback'] as $item) {
            $feedbackData[] = [
                'student_id' => $data['student_id'],
                'staff_id' => $data['staff_id'],
                'academic_context_id' => $academicContext->id,
                'feedback_question_id' => $item['feedback_question_id'],
                'feedback_answer' => $item['feedback_answer'],
            ];
        }

        StudentFeedback::insert($feedbackData);

        return ApiResponseService::success([], 'Student feedback created successfully');
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $studentFeedback = StudentFeedback::query()
            ->with([
                'student:id,full_name,student_code',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.school:id,name',
                'academicContext.subject:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.academicYear:id,title',
                'staff:id,full_name,type',
                'feedbackQuestion:id,question,type',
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

        return ApiResponseService::success($studentFeedback, 'Student feedback retrieved successfully');
    }

    public function getPerStudentData(Request $request, string $studentId)
    {
        $validator = Validator::make($request->all(), [
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'staff_id' => 'nullable|exists:staffs,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'subject_id' => 'nullable|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $filters = $validator->validated();

        $studentFeedbacks = StudentFeedback::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->with([
                'student:id,full_name,student_code',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.school:id,name',
                'academicContext.subject:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.academicYear:id,title',
                'staff:id,full_name,type',
                'feedbackQuestion:id,question,type',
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
            ->when($filters['school_class_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('school_class_id', $val));
            })
            ->when($filters['section_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('section_id', $val));
            })
            ->when($filters['academic_year_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('academic_year_id', $val));
            })
            ->when($filters['subject_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('subject_id', $val));
            })
            ->when($filters['staff_id'] ?? null, function ($query) use ($filters) {
                $query->where('staff_id', $filters['staff_id']);
            })
            ->where('student_id', $studentId)
            ->get();

        if ($studentFeedbacks->isEmpty()) {
            return ApiResponseService::error([], 'No feedback found for this student.', 404);
        }

        // Group answers under a single student object
        $result = [
            'student' => $studentFeedbacks->first()->student,
            'feedback' => $studentFeedbacks->map(function ($feedback) {
                return [
                    'question_id' => $feedback->feedbackQuestion->id,
                    'question'    => $feedback->feedbackQuestion->question,
                    'type'        => $feedback->feedbackQuestion->type,
                    'answer'      => $feedback->feedback_answer->getFormattedValue(),
                    'staff'       => $feedback->staff,
                    'academicContext'       => $feedback->academicContext,
                ];
            })->values(),
        ];

        return ApiResponseService::success($result, 'Student feedback retrieved successfully');
    }

    public function getStaffStatistics(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'staff_id' => 'nullable|exists:staffs,id',
            'subject_id' => 'nullable|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $perPage = $request->get('per_page', 10);
        $search  = $request->get('search');
        $user = $request->user();

        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $filteredDepartment = $filters['department_id'] ?? $departmentId;

        $query = StudentFeedback::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->join('academic_contexts', 'student_feedbacks.academic_context_id', '=', 'academic_contexts.id')
            ->selectRaw('
            student_feedbacks.staff_id,
            academic_contexts.department_id,
            MIN(student_feedbacks.academic_context_id) as academic_context_id,
            ROUND(AVG(student_feedbacks.feedback_answer::numeric), 2) as avg_score, 
            COUNT(DISTINCT student_feedbacks.student_id) as total_submissions
        ')
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'academicContext.academicYear:id,title',
                'staff:id,full_name,type',
                'staff.departments:id,name'
            ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->whereHas('staff', function ($q2) use ($search) {
                        $searchTerm = strtolower($search);

                        $q2->where(function ($inner) use ($searchTerm) {
                            $inner->where('id', 'like', "%$searchTerm%")
                                ->orWhereRaw('LOWER(full_name) LIKE ?', ["%$searchTerm%"])
                                ->orWhereRaw('LOWER(type) LIKE ?', ["%$searchTerm%"]);
                        });
                    });
                });
            })
            ->when($filters['staff_id'] ?? null, fn($q, $staffId) => $q->where('staff_id', $staffId))
            // ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
            //     $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
            //         if ($isStudent) {
            //             $q->where('department_id', $departmentId)
            //                 ->where('school_id', $schoolId);
            //         } else {
            //             $q->whereIn('department_id', $departmentId)
            //                 ->whereIn('school_id', $schoolId);
            //         }
            //     });
            // })
            // ->when($filters['department_id'] ?? null, function ($q, $val) {
            //     $q->whereHas('academicContext', fn($ctx) => $ctx->where('department_id', $val));
            // })
            // ->when($filters['department_id'] ?? null, function ($q, $val) {
            //     $q->whereHas('staff', fn($ctx) => $ctx->whereHas('departments', fn($dep) => $dep->where('id', $val)));
            // })
            // ->when($filteredDepartment, function ($q) use ($filteredDepartment, $isStudent) {
            //     $q->whereHas('staff', function ($staffQuery) use ($filteredDepartment, $isStudent) {
            //         $staffQuery->whereHas('departments', function ($depQuery) use ($filteredDepartment, $isStudent) {
            //             if (is_array($filteredDepartment)) {
            //                 $depQuery->whereIn('departments.id', $filteredDepartment);
            //             } else {
            //                 $depQuery->where('departments.id', $filteredDepartment);
            //             }
            //         });
            //     });
            // })

            ->when($filteredDepartment, function ($q) use ($filteredDepartment) {
                if (is_array($filteredDepartment)) {
                    $q->whereIn('academic_contexts.department_id', $filteredDepartment);
                } else {
                    $q->where('academic_contexts.department_id', $filteredDepartment);
                }
            })
            ->when($filters['school_class_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('school_class_id', $val));
            })
            ->when($filters['section_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('section_id', $val));
            })
            ->when($filters['academic_year_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('academic_year_id', $val));
            })
            ->when($filters['subject_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('subject_id', $val));
            })
            ->groupBy('student_feedbacks.staff_id', 'academic_contexts.department_id')
            ->orderBy('avg_score', 'desc');

        $staffStats = $query->paginate($perPage);

        return ApiResponseService::success($staffStats, 'Staff feedback statistics fetched successfully');
    }

    public function getPerStaffData(Request $request, string $staffId)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'subject_id' => 'nullable|exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $filters = $validator->validated();

        $filteredDepartment = $filters['department_id'] ?? $departmentId;

        $studentFeedbacks = StudentFeedback::query()
            ->tap(fn ($query) => AcademicYearScope::apply($query, $filters['academic_year_id'] ?? null, 'academicContext', false, (array) $schoolId))
            ->selectRaw('
                staff_id,
                MIN(academic_context_id) as academic_context_id,
                feedback_question_id, 
                ROUND(AVG(feedback_answer::numeric), 2) as question_avg, 
                COUNT(DISTINCT student_id) as total_submissions
            ')
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.school:id,name',
                'academicContext.subject:id,name',
                'academicContext.academicYear:id,title',
                'staff:id,full_name,type',
                'feedbackQuestion:id,question,type',
                'staff.departments:id,name'
            ])
            // ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
            //     $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
            //         if ($isStudent) {
            //             $q->where('department_id', $departmentId)
            //                 ->where('school_id', $schoolId);
            //         } else {
            //             $q->whereIn('department_id', $departmentId)
            //                 ->whereIn('school_id', $schoolId);
            //         }
            //     });
            // })
            // ->when($filters['department_id'] ?? null, function ($q, $val) {
            //     $q->whereHas('academicContext', fn($ctx) => $ctx->where('department_id', $val));
            // })
            ->when($filteredDepartment, function ($q) use ($filteredDepartment, $isStudent) {
                $q->whereHas('staff', function ($staffQuery) use ($filteredDepartment, $isStudent) {
                    $staffQuery->whereHas('departments', function ($depQuery) use ($filteredDepartment, $isStudent) {
                        if (is_array($filteredDepartment)) {
                            $depQuery->whereIn('departments.id', $filteredDepartment);
                        } else {
                            $depQuery->where('departments.id', $filteredDepartment);
                        }
                    });
                });
            })
            ->when($filters['school_class_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('school_class_id', $val));
            })
            ->when($filters['section_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('section_id', $val));
            })
            ->when($filters['academic_year_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('academic_year_id', $val));
            })
            ->when($filters['subject_id'] ?? null, function ($q, $val) {
                $q->whereHas('academicContext', fn($ctx) => $ctx->where('subject_id', $val));
            })
            ->where('staff_id', $staffId)
            ->groupBy('staff_id', 'feedback_question_id')
            ->get();

        if ($studentFeedbacks->isEmpty()) {
            return ApiResponseService::error([], 'No feedback found for this staff.', 404);
        }

        $overallAvg = round($studentFeedbacks->avg('question_avg'), 2);
        /* use max instead of sum because likely the same student answered q1 will be the same to asnwer q2 and q3 
        if it was sum it will give a high nubmber of answers not the actual students did the feedback form */
        $maxTotalSubmissions = $studentFeedbacks->max('total_submissions');

        // Group answers under a single staff object
        $result = [
            'staff' => $studentFeedbacks->first()->staff,
            'academicContext' => $studentFeedbacks->first()->academicContext,
            'summary' => [
                'overall_avg_score' => $overallAvg,
                'overall_percentage' => round(($overallAvg / 5) * 100, 2),
                'total_submissions' => $maxTotalSubmissions,
            ],
            'feedback' => $studentFeedbacks->map(function ($feedback) {
                $avg = (float) $feedback->question_avg;
                return [
                    'question_id' => $feedback->feedbackQuestion->id,
                    'question'    => $feedback->feedbackQuestion->question,
                    'type'        => $feedback->feedbackQuestion->type,
                    'avg_score'     => $avg,
                    'percentage' => round(($avg / 5) * 100, 2),
                    'total_submissions' => $feedback->total_submissions,
                    // 'staff'       => $feedback->staff,
                    // 'academicContext'       => $feedback->academicContext,
                ];
            })->values(),
        ];

        return ApiResponseService::success($result, 'Staff feedback retrieved successfully');
    }


    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $studentFeeback = StudentFeedback::query()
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

        $validator = Validator::make($request->all(), [
            'feedback_question_id' => 'required|exists:feedback_questions,id',
            'feeback_answer' => ['required', new Enum(FeedbackAnswerEnum::class)],
            'staff_id' => 'required|exists:staffs,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $studentFeeback->update($validator->validated());

        return ApiResponseService::success($studentFeeback, 'Student feedback updated successfully');
    }


    public function destroy(Request $request, string $studentId)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'required|exists:staffs,id',
            'academic_context_id' => 'required|exists:academic_contexts,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        // Build query for feedbacks with studentId + filters + permission filter
        $query = StudentFeedback::query()
            ->where('student_id', $studentId)
            ->where('staff_id', $filters['staff_id'])
            ->where('academic_context_id', $filters['academic_context_id'])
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
            });

        // Check if any feedback exists before deleting
        if (!$query->exists()) {
            return ApiResponseService::error([], 'No feedback found to delete', 404);
        }

        // Delete the feedbacks
        $deletedCount = $query->delete();

        return ApiResponseService::success(null, 'Student feedback deleted successfully');
    }
}
