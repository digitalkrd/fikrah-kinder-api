<?php

namespace App\Http\Controllers\Api;

use App\Models\School;
use App\Enums\RoleEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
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
            ->with(['schoolType:id,name'])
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
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $schoolId = $user->student?->school_id;
        } else if ($user->role_id !== RoleEnum::ADMIN->value) {
            $isStudent = false;
             $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        } else {
            $isStudent = false;
            $schoolId = false;
        }
        
        $schools = School::query()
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
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();

        $school = School::create($data);

        return ApiResponseService::success($school, 'School created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $school = School::with(['schoolType:id,name'])->findOrFail($id);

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
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $school->update($validator->validated());

        return ApiResponseService::success($school, 'School updated successfully');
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
