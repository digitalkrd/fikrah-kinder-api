<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Helpers\PermissionHelper;
use App\Services\ApiResponseService;
use Symfony\Component\HttpFoundation\Response;

class CheckPermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $permissionList = explode('|', $permissions);
        $user = $request->user();

        if (!PermissionHelper::hasPermission($user, $permissionList)) {
            return ApiResponseService::error(
                null,
                'Unauthorized',
                403
            );
        }
        return $next($request);
    }
}