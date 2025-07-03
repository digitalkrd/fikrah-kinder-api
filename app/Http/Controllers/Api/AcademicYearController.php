<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusEnum;
use App\Models\Department;
use App\Models\AcademicYear;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Jobs\updateAcademicYearJob;
use App\Http\Controllers\Controller;
use App\Jobs\updateAcademicYearData;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class AcademicYearController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $academicYears = AcademicYear::query()
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('title', 'like', "%$search%")
            )
            ->orderBy('sort')
            ->paginate($perPage);

        return ApiResponseService::success($academicYears, 'Academic years fetched successfully');
    }

    public function getAcademicYearList()
    {
        $academicYears = AcademicYear::query()
            ->select('id', 'title')
            ->orderBy('sort')
            ->get();

        return ApiResponseService::success($academicYears, 'Academic year list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255|unique:academic_years,title',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            //'sort' => 'required|integer|unique:academic_years,sort',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['sort'] = 1;

        $academicYear = AcademicYear::create($validator->validated());

        return ApiResponseService::success($academicYear, 'Academic year created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $academicYear = AcademicYear::findOrFail($id);

        return ApiResponseService::success($academicYear, 'Academic year retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $academicYear = AcademicYear::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', Rule::unique('academic_years', 'title')->ignore($academicYear->id)],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            //'sort' => ['required', 'integer', Rule::unique('academic_years', 'sort')->ignore($academicYear->id)],
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $academicYear->update($validator->validated());

        return ApiResponseService::success($academicYear, 'Academic year updated successfully');
    }

    public function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'academic_year_id' => 'required|exists:academic_years,id',
            'status_id' => 'required|exists:statuses,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $statusId = $request->status_id;
        $academicYearId = $request->academic_year_id;

        if ($statusId == StatusEnum::ACTIVE->value) {
            AcademicYear::where('id', '!=', $academicYearId)
                ->update(['status_id' => StatusEnum::INACTIVE->value]);

            Department::query()->update(['academic_year_id' => $academicYearId]);

            //updateAcademicYearJob::dispatch();
        }

        $academicYear = AcademicYear::find($academicYearId);
        $academicYear->update(['status_id' => $statusId]);

        return ApiResponseService::success($academicYear, 'Academic year status updated successfully');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $academicYear = AcademicYear::findOrFail($id);
        $academicYear->delete();

        return ApiResponseService::success(null, 'Academic year deleted successfully');
    }
}
