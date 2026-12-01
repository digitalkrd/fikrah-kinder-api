<?php

namespace App\Http\Middleware;

use App\Helpers\UtilityHelper;
use App\Services\ApiResponseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows only the platform super admin (role "super_admin").
 * Used for platform-wide data that is not owned by one school:
 * schools, languages, religions, guardians and the action log.
 */
class SuperAdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! UtilityHelper::isSuperAdmin($user)) {
            return ApiResponseService::error(null, 'Unauthorized', 403);
        }

        return $next($request);
    }
}
