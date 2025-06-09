<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Homework;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class HomeworkController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homeworks = Homework::query()
            ->with(['academicContext.semester:id,name', 'academicContext.department:id,name', 'academicContext.schoolClass:id,name', 'academicContext.section:id,name', 'academicContext.subject:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('title', 'like', "%$search%")
            )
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
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($homeworks, 'homeworks fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:homeworks,title',
            'department_id' => 'required|exists:departments,id',
            'semester_id' => 'required|exists:semesters,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'subject_id' => 'required|exists:subjects,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'mark' => 'required|numeric',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        $academicContext = AcademicContext::create([
            'school_id' => $department->school_id,
            'academic_year_id' => $department->academic_year_id,
            'department_id' => $data['department_id'],
            'semester_id' => $data['semester_id'],
            'school_class_id' => $data['school_class_id'],
            'section_id' => $data['section_id'],
            'subject_id' => $data['subject_id'],
        ]);

        $data = Arr::except($data, ['school_class_id', 'section_id', 'subject_id', 'department_id']);
        $data['added_by'] = $request->user()->id;
        $data['academic_context_id'] = $academicContext->id;

        $homework = Homework::create($data);

        return ApiResponseService::success($homework, 'Homework created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homework = Homework::query()
            ->with([
                'academicContext.academicYear:id,title',
                'academicContext.semester:id,name',
                'academicContext.department:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.subject:id,name',
                'addedBy:id,name'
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

        return ApiResponseService::success($homework, 'Homework retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homework = Homework::query()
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
            'title' => ['required', 'string', 'max:255', Rule::unique('homeworks', 'title')->ignore($homework->id)],
            'department_id' => 'required|exists:departments,id',
            'semester_id' => 'required|exists:semesters,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'required|exists:sections,id',
            'subject_id' => 'required|exists:subjects,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after:start_date',
            'mark' => 'required|numeric',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        AcademicContext::query()
            ->where('id', $homework->academic_context_id)
            ->update([
                'school_id' => $department->school_id,
                'academic_year_id' => $department->academic_year_id,
                'department_id' => $data['department_id'],
                'semester_id' => $data['semester_id'],
                'school_class_id' => $data['school_class_id'],
                'section_id' => $data['section_id'],
                'subject_id' => $data['subject_id'],
            ]);

        $data = Arr::except($data, ['school_class_id', 'section_id', 'subject_id', 'department_id']);

        $homework->update($data);

        return ApiResponseService::success($homework, 'Homework updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getHomeworkFilters($user);

        $homework = Homework::query()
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

        $homework->delete();

        return ApiResponseService::success(null, 'Homework deleted successfully');
    }

    private function getHomeworkFilters(User $user): array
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
