<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;

class ApiResponseService
{
    public static function success($data = [], $message = 'Success', $status = 200): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error($details = null, $message = 'Error', $status = 500): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'message' => $message,
            'data' => $details,
        ], $status);
    }

    public static function validation($errors = [], $message = 'Validation Error', $status = 422): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'message' => $message,
            'data' => $errors,
        ], $status);
    }
}
