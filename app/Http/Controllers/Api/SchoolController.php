<?php

namespace App\Http\Controllers\Api;

use App\Enums\AcademicKindEnum;
use App\Models\Staff;
use App\Models\School;
use App\Enums\RoleEnum;
use App\Models\Setting;
use App\Enums\StatusEnum;
use App\Models\Department;
use Illuminate\Support\Arr;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Services\SchoolService;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Support\Facades\Validator;

class SchoolController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $schools = School::query()
            ->with(['schoolType:id,name', 'attachment'])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhereRaw('LOWER(name) LIKE LOWER(?)', ["%$search%"]);
                })
            )
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->through(function ($school) {
                $school->academic_kind = $school->academic_kind ? AcademicKindEnum::fromValue($school->academic_kind) : null;
                return $school;
            });

        return ApiResponseService::success($schools, 'Schools fetched successfully');
    }

    public function getSchoolList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $schools = School::query()
            ->with('attachment')
            ->select('id', 'name', 'academic_kind')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('id', $schoolId);
                } else {
                    $query->whereIn('id', $schoolId);
                }
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($school) {
                $school->academic_kind = $school->academic_kind ? AcademicKindEnum::fromValue($school->academic_kind) : null;
                return $school;
            });

        return ApiResponseService::success($schools, 'Schools list fetched successfully');
    }

    public function getAcademicKinds()
    {
        $academicKinds = AcademicKindEnum::values();

        return ApiResponseService::success($academicKinds, 'Acadmeic kinds fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, SchoolService $schoolService)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:schools,name',
            'school_type_id' => 'required|exists:school_types,id',
            'academic_kind' => ['nullable', new Enum(AcademicKindEnum::class)],
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $attachment = $data['attachment'] ?? null;

        $schoolData = Arr::except($data, ['attachment']);

        $school = School::create($schoolData);

        $schoolService->handleNewSchoolSetup($school, $request->user());

        $uploadedAttachment = null;
        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'schools/attachments',
                $request->user()->id,
                'App\Models\School',
                $school->id,
            );
        }

        return ApiResponseService::success([
            'school' => $school,
            'attachment' => $uploadedAttachment,
        ], 'School created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $school = School::with(['schoolType:id,name', 'attachment'])->findOrFail($id);

        $school->academic_kind = $school->academic_kind ? AcademicKindEnum::fromValue($school->academic_kind) : null;

        return ApiResponseService::success($school, 'School retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $school = School::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('schools', 'name')->ignore($school->id)],
            'school_type_id' => 'required|exists:school_types,id',
            'academic_kind' => ['nullable', new Enum(AcademicKindEnum::class)],
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $attachment = $data['attachment'] ?? null;
        $existingFile = $school?->attachment?->file_path;
        $schoolData = Arr::except($data, ['attachment']);

        $school->update($schoolData);

        $uploadedAttachment = null;
        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'schools/attachments',
                $request->user()->id,
                'App\Models\School',
                $school->id,
                $existingFile
            );
        }


        return ApiResponseService::success([
            'school' => $school->fresh(),
            'attachment' => $uploadedAttachment,
        ], 'School updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $school = School::findOrFail($id);
        $school->delete();

        return ApiResponseService::success(null, 'School deleted successfully');
    }
}
