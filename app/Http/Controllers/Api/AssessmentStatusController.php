<?php

namespace App\Http\Controllers\Api;

use App\Enums\AssessmentStatusEnum;
use App\Enums\NationalityEnum;
use App\Models\Religion;
use App\Rules\UniqueRule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class AssessmentStatusController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request) {}

    public function getAssessmentStatusList()
    {
        $assessmentStatuses = AssessmentStatusEnum::values();

        return ApiResponseService::success($assessmentStatuses, 'Assessment statuses list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request) {}

    /**
     * Display the specified resource.
     */
    public function show(string $id) {}

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id) {}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id) {}
}
