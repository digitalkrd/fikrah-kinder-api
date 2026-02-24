<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatusEnum;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;

class StatusController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $type = $request->get('type');

        $statuses = collect(StatusEnum::cases())
            ->filter(function ($status) use ($type) {
                return match ($type) {
                    'attendance' => in_array($status, [StatusEnum::PRESENT, StatusEnum::ABSENT]),
                    'boolean'    => in_array($status, [StatusEnum::ACTIVE, StatusEnum::INACTIVE]),
                    'approval'    => in_array($status, [StatusEnum::PENDING, StatusEnum::APPROVED, StatusEnum::REJECTED]),
                    'final'      => $status === StatusEnum::FINAL,
                    'student'    => in_array($status, [StatusEnum::ACTIVE, StatusEnum::INACTIVE, StatusEnum::SUSPENDED, StatusEnum::TRANSFERED, StatusEnum::GRADUATED]),
                    'warehouse'    => in_array($status, [StatusEnum::BROKEN, StatusEnum::WORKING, StatusEnum::MAINTENANCE]),
                    default      => true, // Return all if no type or unknown
                };
            })
            ->map(fn($status) => [
                'id' => $status->value,
                'name' => $status->name,
                'label' => $status->label(),
            ])
            ->values();

        return ApiResponseService::success($statuses, 'Statuses fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
