<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Models\User;
use App\Models\Staff;
use App\Models\School;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Models\Language;
use App\Enums\StatusEnum;
use App\Enums\FeeTypeEnum;
use Illuminate\Http\Request;
use App\Enums\SchoolTypeEnum;
use App\Helpers\UtilityHelper;
use App\Services\StudentService;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Hash;
use App\Models\StudentFeeTransaction;
use App\Models\ExpectedPaymentPercentage;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{

    public function login(Request $request, StudentService $studentService)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = User::with('language')
            ->where('email', $request->email)
            ->orWhere('code', $request->email)
            ->orWhere('phone_number', $request->email)
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return ApiResponseService::error(null, __('trans.invalid_credentials'), 401);
        }

        $isStudent = UtilityHelper::isStudent($user);
        $userDetail = null;
        $expectedPercentage = null;
        $actualPaidPercentage = null;
        $debtAfterAllDiscounts = 0;

        if ($isStudent) {
            $userDetail = Student::query()
                ->where('user_id', $user->id)
                ->where('status_id', StatusEnum::ACTIVE->value)
                ->first();

            if (!$userDetail) {
                return ApiResponseService::error(null, __('trans.account_inactive'), 401);
            }

            $schoolId = $userDetail->school_id;

            $balanceData = $studentService->getDebtAndCreditBalance($userDetail);
            $totalCredit = $balanceData['total_credit'];
            $debtAfterAllDiscounts = $balanceData['debt_after_all_discounts'];

            $expectedPercentage = ExpectedPaymentPercentage::query()
                ->where('school_id', $schoolId)
                ->where('date', '<=', now()->toDateString())
                ->orderByDesc('date')
                ->value('percentage');

            $actualPaidPercentage = $debtAfterAllDiscounts > 0
                ? round(($totalCredit / $debtAfterAllDiscounts) * 100, 2)
                : 100;
            //dd($actualPaidPercentage, $debtAfterAllDiscounts);

            if ($userDetail->has_expected_payment_percentage && $expectedPercentage && $actualPaidPercentage < $expectedPercentage) {
                return ApiResponseService::error([
                    'expected_percentage' => $expectedPercentage,
                    'actual_paid_percentage' => $actualPaidPercentage,
                ], __('trans.payment_behind_schedule'), 401);
            }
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
        $isStudent = UtilityHelper::isStudent($user);
        $isBologna = null;
        if ($isStudent) {
            $userDetail = Student::where('user_id', $user->id)->first();
            $departmentId = $userDetail?->department_id;
            $schoolId = $userDetail?->school_id;
            $isBologna = UtilityHelper::isBolognaStudent($userDetail);

            $balance = app(StudentService::class)->getDebtAndCreditBalance($userDetail, true);
            $totalCredit = $balance['total_credit'];
            $debtAfterAllDiscounts = $balance['debt_after_all_discounts'];
            $remainingBalance = $totalCredit - $debtAfterAllDiscounts;

            $actualPaidPercentage = $debtAfterAllDiscounts > 0
                ? round(($totalCredit / $debtAfterAllDiscounts) * 100, 2)
                : 100;

            // Append custom attribute dynamically
            $userDetail->remaining_balance = round($remainingBalance, 2);
            $userDetail->paid_percentage = $actualPaidPercentage;
        } else {
            [$isStudent,  $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
            $userDetail = Staff::query()
            ->with([
                // 'user:id,name,phone_number,email,role_id',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                // 'addedBy:id,name',
                'classSubjects' => function ($query) use ($schoolId) {
                    AcademicYearScope::apply($query);
                    $query->whereHas('academicContext', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                },
                'classSubjects.academicContext.schoolClass:id,name',
                'classSubjects.academicContext.section:id,name',
                'classSubjects.academicContext.subject:id,name',
                'classSubjects.academicContext.school:id,name',
                'classSubjects.academicContext.academicYear:id,title',
                'classSubjects.academicContext.department:id,name',
                'classSubjects.academicContext.semester:id,name',
                'attachments',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->where('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->where('school_id', $schoolId);
                    });
                } else {
                    $query->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $query->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                }
            })
            ->where('user_id', $user->id)
            ->firstOrFail();
            $isBologna = UtilityHelper::isBolognaStaff($userDetail);
        }

        return ApiResponseService::success([
            'user' => $currentUser->load('attachment'),
            'role' => $user->role?->name,
            'permissions' => $permissions,
            'permission_ids' => $permissionIds,
            'is_student' => $isStudent,
            'is_bologna' => $isBologna,
            'user_detail' => $userDetail,
        ], 'User profile fetched successfully');
    }

    public function changeLanguage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'lang' => 'required|exists:languages,name',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $language = Language::where('name', $data['lang'])->first();

        $user = $request->user();
        $user->language_id = $language->id;
        $user->save();

        return ApiResponseService::success([
            'lang' => $data['lang'],
            'user' => $user->load('language'),
        ], 'Language changed successfully');
    }

    public function updateProfileImage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'attachment' => 'required|file|mimes:jpeg,jpg,png,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $user = $request->user();

        $attachment = $data['attachment'] ?? null;
        $existingFile = $user?->attachment?->file_path;

        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'profile/attachments',
                $user->id,
                'App\Models\User',
                $user->id,
                $existingFile
            );
        }

        return ApiResponseService::success($uploadedAttachment, 'Profile image updated successfully');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponseService::success([], 'Logged out successfully');
    }
}
