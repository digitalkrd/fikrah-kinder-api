<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleEnum;
use App\Enums\SubjectTypeEnum;
use App\Helpers\FileUploadHelper;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Models\AcademicContext;
use App\Models\Department;
use App\Models\StudentClassSubject;
use App\Models\Subject;
use App\Rules\UniqueRule;
use App\Services\ApiResponseService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
            'department_id' => 'nullable|exists:departments,id',
            'subject_type' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);


        $subjects = Subject::query()
            ->with([
                'status:id,name',
                'addedBy:id,name',
                'department:id,name',
                'moduleDescriptorAttachment',
                'bolognaProcessProgramAttachment',
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->when(
                !empty($filters['semester_id']),
                function ($query) use ($filters) {
                    $query->whereHas('academicContexts', function ($q) use ($filters) {
                        //$q->where('subject_id', '!=', null); // This links subject to academic context

                        // if (!empty($filters['department_id'])) {
                        //     $q->where('department_id', $filters['department_id']);
                        // }

                        if (!empty($filters['semester_id'])) {
                            $q->where('semester_id', $filters['semester_id']);
                        }
                    });
                }
            )
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->when(isset($filters['subject_type']) && $filters['subject_type'] == SubjectTypeEnum::THEORY->value, fn($q) => $q->whereNotNull('theory'))
            ->when(isset($filters['subject_type']) && $filters['subject_type'] == SubjectTypeEnum::PRACTICAL->value, fn($q) => $q->whereNotNull('practical'))
            ->when(isset($filters['department_id']), fn($q) => $q->where('department_id', $filters['department_id']))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($subjects, 'Subjects fetched successfully');
    }

    public function getSubjectList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $isTeacher = UtilityHelper::isTeacher($user);
        $classSubjects = [];
        $subjectIds = [];
        $filters = $validator->validated();
        $semesterId = $filters['semester_id'] ?? null;
        $schoolClassId = $filters['school_class_id'] ?? null;
        $sectionId = $filters['section_id'] ?? null;
        $classSubjects = null;
        $subjectIds = [];

        if ($isTeacher) {

            $classSubjects = $user->staff?->classSubjects;

            if ($semesterId) {
                // Filter only classSubjects whose academicContext has the matching semester_id
                $classSubjects = $classSubjects->filter(function ($cs) use ($semesterId) {
                    return $cs->academicContext?->semester_id == $semesterId;
                });
            }

            if ($schoolClassId) {
                // Filter only classSubjects whose academicContext has the matching school_class_id
                $classSubjects = $classSubjects->filter(function ($cs) use ($schoolClassId) {
                    return $cs->academicContext?->school_class_id == $schoolClassId;
                });
            }

            if ($sectionId) {
                // Filter only classSubjects whose academicContext has the matching section_id
                $classSubjects = $classSubjects->filter(function ($cs) use ($sectionId) {
                    return $cs->academicContext?->section_id == $sectionId;
                });
            }

            $subjectIds = $classSubjects
                ?->pluck('academicContext.subject_id')
                ->filter()
                ->unique()
                ->toArray() ?? [];
                
        } else if (!$isTeacher && $schoolClassId && $sectionId) {

            $currentDepartmentId = $filters['department_id']
                ?? ($isStudent ? $departmentId : ($departmentId[0] ?? $departmentId));

            $academicYearId = Department::query()->where('id', $currentDepartmentId)->value('academic_year_id');

            $classSubjects = AcademicContext::query()
                ->where('academic_year_id', $academicYearId)
                ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                    if ($isStudent) {
                        $query->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $query->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                })
                ->where('school_class_id', $schoolClassId)
                ->where('section_id', $sectionId)
                ->when(!empty($semesterId), fn($query) => $query->where('semester_id', $semesterId))
                ->when(isset($filters['department_id']), fn($q) => $q->where('department_id', $filters['department_id']))
                ->get();

            $subjectIds = $classSubjects
                ?->pluck('subject_id')
                ->filter()
                ->unique()
                ->toArray() ?? [];
        }

        $subjects = Subject::query()
            ->select('id', 'name')
            ->when($isTeacher || (!$isTeacher && $schoolClassId && $sectionId), fn($q) => $q->whereIn('id', $subjectIds))
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->when(isset($filters['department_id']), fn($q) => $q->where('department_id', $filters['department_id']))
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($subjects, 'Subject list fetched successfully');
    }

    public function getSubjectTypes()
    {
        $subjectTypes = SubjectTypeEnum::values();

        return ApiResponseService::success($subjectTypes, 'Subject types fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // 'name' => ['required', 'string', 'max:255', UniqueRule::for('subjects', 'name', $request->user())],

            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('subjects')->where(function ($query) use ($request) {
                    return $query->where('department_id', $request->department_id)
                        ->whereNull('deleted_at');
                }),
            ],
            'credit' => 'nullable|numeric',
            'on_campus' => 'nullable|integer',
            'off_campus' => 'nullable|integer',
            'theory' => 'nullable|integer',
            'practical' => 'nullable|integer',
            'module_code' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('subjects')->where(function ($query) use ($request) {
                    return $query->where('department_id', $request->department_id)
                        ->whereNull('deleted_at');
                }),
            ],
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
            'module_descriptor_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'bologna_process_program_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();

        $attachment = $data['module_descriptor_attachment'] ?? null;
        $bolognaProcessProgramAttachment = $data['bologna_process_program_attachment'] ?? null;
        $data = Arr::except($data, ['module_descriptor_attachment', 'bologna_process_program_attachment']);

        $data['added_by'] = $user->id;
        //$data['department_id'] = $departmentId;
        $data['school_id'] = $schoolId;

        $subject = Subject::create($data);

        $uploadedAttachment = null;
        $uploadedBolognaProcessProgramAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'subjects/attachments',
                $request->user()->id,
                'App\Models\Subject',
                $subject->id,
            );
        }

        if ($bolognaProcessProgramAttachment) {
            $uploadedBolognaProcessProgramAttachment = FileUploadHelper::uploadAttachment(
                $bolognaProcessProgramAttachment,
                'subjects/bologna-process-programs',
                $request->user()->id,
                'App\Models\Subject',
                $subject->id,
            );
        }

        return ApiResponseService::success([
            'subject' => $subject,
            'attachment' => $uploadedAttachment,
            'bologna_process_program_attachment' => $uploadedBolognaProcessProgramAttachment,
        ], 'Subject created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $subject = Subject::query()
            ->with([
                'status:id,name',
                'addedBy:id,name',
                'department:id,name',
                'moduleDescriptorAttachment',
                'bolognaProcessProgramAttachment',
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

        return ApiResponseService::success($subject, 'Subject retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $subject = Subject::query()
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


        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('subjects')
                    ->where(function ($query) use ($request) {
                        return $query->where('department_id', $request->department_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($subject->id),
            ],
            'credit' => 'nullable|numeric',
            'on_campus' => 'nullable|integer',
            'off_campus' => 'nullable|integer',
            'theory' => 'nullable|integer',
            'practical' => 'nullable|integer',
            'module_code' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('subjects')
                    ->where(function ($query) use ($request) {
                        return $query->where('department_id', $request->department_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($subject->id),
            ],
            'status_id' => 'required|exists:statuses,id',
            'department_id' => 'required|exists:departments,id',
            'module_descriptor_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'bologna_process_program_attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $attachment = $data['module_descriptor_attachment'] ?? null;
        $bolognaProcessProgramAttachment = $data['bologna_process_program_attachment'] ?? null;
        $existingFile = $subject?->moduleDescriptorAttachment?->file_path;
        $existingBolognaFile = $subject?->bolognaProcessProgramAttachment?->file_path;

        $data = Arr::except($data, ['module_descriptor_attachment', 'bologna_process_program_attachment']);

        $subject->update($data);

        $uploadedAttachment = null;
        $uploadedBolognaProcessProgramAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'subjects/attachments',
                $request->user()->id,
                'App\Models\Subject',
                $subject->id,
                $existingFile
            );
        }

        if ($bolognaProcessProgramAttachment) {
            $uploadedBolognaProcessProgramAttachment = FileUploadHelper::uploadAttachment(
                $bolognaProcessProgramAttachment,
                'subjects/bologna-process-programs',
                $request->user()->id,
                'App\Models\Subject',
                $subject->id,
                $existingBolognaFile
            );
        }

        return ApiResponseService::success([
            'subject' => $subject->fresh(),
            'attachment' => $uploadedAttachment,
            'bologna_process_program_attachment' => $uploadedBolognaProcessProgramAttachment,
        ], 'Subject updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $subject = Subject::query()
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
        $subject->delete();

        return ApiResponseService::success(null, 'Subject deleted successfully');
    }
}
