<?php

namespace App\Http\Controllers\Api;

use App\Models\School;
use App\Enums\RoleEnum;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\ApiResponseService;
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
                $q->where('id', 'like', "%$search%")
                    ->orWhere('name', 'like', "%$search%")
            )
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($schools, 'Schools fetched successfully');
    }

    public function getSchoolList(Request $request)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $schools = School::query()
            ->with('attachment')
            ->select('id', 'name')
            ->when($schoolId, function ($query) use ($isStudent, $schoolId) {
                if ($isStudent) {
                    $query->where('id', $schoolId);
                } else {
                    $query->whereIn('id', $schoolId);
                }
            })
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($schools, 'Schools list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:schools,name',
            'school_type_id' => 'required|exists:school_types,id',
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $attachment = $data['attachment'] ?? null;

        $schoolData = Arr::except($data, ['attachment']);

        $school = School::create($schoolData);

        $settings = Setting::select('key', 'value')->where('school_id', 1)->get();
        $newSettings = $settings->map(function ($setting) use ($school) {
            return [
                'key' => $setting->key,
                'value' => $setting->value,
                'school_id' => $school->id,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        })->toArray();

        Setting::insert($newSettings);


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
