<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Student;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), 'Validation failed');
        }

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return ApiResponseService::error(null, 'Invalid credentials', 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return ApiResponseService::success([
            'token' => $token,
            'user' => $user,
        ], 'Login successful');
    }

    public function me(Request $request)
    {
        $currentUser = $request->user();
        // Clone BEFORE loading any relationships
        $user = clone $currentUser;
        $user->load('role.permissions');

        $permissions = $user->role?->permissions->pluck('name') ?? collect();
        $permissionIds = $user->role?->permissions->pluck('id') ?? collect();

        $userDetail = null;
        $isStudent = $user->role_id === RoleEnum::STUDENT->value;
        if ($isStudent) {
            $userDetail = Student::where('user_id', $user->id)->first();
        } else {
            $userDetail = Staff::with(['departments', 'schools'])->where('user_id', $user->id)->first();
        }

        return ApiResponseService::success([
            'user' => $currentUser,
            'role' => $user->role?->name,
            'permissions' => $permissions,
            'permission_ids' => $permissionIds,
            'is_student' => $isStudent,
            'user_detail' => $userDetail,
        ], 'User profile fetched successfully');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponseService::success([], 'Logged out successfully');
    }
}
