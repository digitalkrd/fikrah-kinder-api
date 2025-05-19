<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ActionLog;
use App\Services\ApiResponseService;

class ActionLogController extends Controller
{
    /**
     * Display a paginated listing of the resource.
     */
    public function index(Request $request)
    {
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        $logs = ActionLog::query()
            ->with(['user:id,name', 'addedBy:id,name'])
            ->when(
                $search,
                fn($q) =>
                $q->where(
                    fn($sub) =>
                    $sub->where('id', 'like', "%$search%")
                        ->orWhere('user_id', 'like', "%$search%")
                        ->orWhere('action', 'like', "%$search%")
                )
            )
            ->when($startDate, fn($q) => $q->where('created_at', '>=', $startDate))
            ->when($endDate, fn($q) => $q->where('created_at', '<=', $endDate))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($logs, 'Logs fetched successfully');
    }


    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $log = ActionLog::query()
            ->with(['user:id,name', 'addedBy:id,name'])
            ->findOrFail($id);

        return ApiResponseService::success($log, 'Log retrieved successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $log = ActionLog::findOrFail($id);

        $log->delete();

        return ApiResponseService::success(null, 'Action log deleted successfully');
    }
}
