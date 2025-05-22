<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Arr;
use App\Services\ApiResponseService;


class NotificationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');

        $notifications = Notification::query()
            ->with(['addedBy:id,name'])
            ->when($search, function ($query) use ($search) {
                $query->where('id', 'like', "%$search%")
                    ->orWhere('title->en', 'like', "%$search%")
                    ->orWhere('title->ar', 'like', "%$search%")
                    ->orWhere('title->kr', 'like', "%$search%");
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($notifications, 'Notifications fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|array',
            'title.en' => 'required|string',
            'title.ar' => 'required|string',
            'title.kr' => 'required|string',
            'body' => 'nullable|array',
            'body.en' => 'nullable|string',
            'body.ar' => 'nullable|string',
            'body.kr' => 'nullable|string',
            'school_id' => 'nullable|exists:schools,id',
            'department_id' => 'nullable|exists:departments,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'section_id' => 'nullable|exists:sections,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'student_id' => 'nullable|exists:students,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $data = $validator->validated();
        $data['added_by'] = $request->user()->id;

        $notification = Notification::create($data);

        return ApiResponseService::success($notification, 'Notification created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $notification = Notification::with(['school:id,name', 'department:id,name', 'subject:id,name', 'schoolClass:id,name', 'section:id,name', 'student:id,full_name_as_passport', 'addedBy:id,name'])->findOrFail($id);

        return ApiResponseService::success($notification, 'Notification retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $notification = Notification::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => 'required|array',
            'title.en' => 'required|string',
            'title.ar' => 'required|string',
            'title.kr' => 'required|string',
            'body' => 'nullable|array',
            'body.en' => 'nullable|string',
            'body.ar' => 'nullable|string',
            'body.kr' => 'nullable|string',
            'school_id' => 'nullable|exists:schools,id',
            'department_id' => 'nullable|exists:departments,id',
            'subject_id' => 'nullable|exists:subjects,id',
            'section_id' => 'nullable|exists:sections,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'student_id' => 'nullable|exists:students,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $notification->update($validator->validated());

        return ApiResponseService::success($notification->fresh(), 'Notification updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $notification = Notification::findOrFail($id);
        $notification->delete();

        return ApiResponseService::success(null, 'Notification deleted successfully');
    }
}
