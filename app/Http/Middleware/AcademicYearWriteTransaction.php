<?php

namespace App\Http\Middleware;

use App\Database\AcademicYearLocks;
use App\Services\ApiResponseService;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AcademicYearWriteTransaction
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        try {
            // If a batch reaches a locked record, undo its earlier writes too.
            return DB::transaction(function () use ($next, $request) {
                $response = $next($request);
                if ($response->getStatusCode() >= 400) {
                    throw new HttpResponseException($response);
                }

                return $response;
            });
        } catch (HttpResponseException $exception) {
            return $exception->getResponse();
        } catch (QueryException $exception) {
            if (! str_contains($exception->getMessage(), AcademicYearLocks::MESSAGE)) {
                throw $exception;
            }

            return ApiResponseService::error(
                ['code' => AcademicYearLocks::MESSAGE],
                'This academic year is locked. Ask a school administrator to unlock it before making corrections.',
                409
            );
        }
    }
}
