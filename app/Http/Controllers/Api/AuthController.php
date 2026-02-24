<?php

namespace App\Http\Controllers\Api;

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

            $transactions = StudentFeeTransaction::query()
                ->with([
                    'student:id,full_name,current_school_class_id,current_section_id',
                    'student.schoolClass:id,name',
                    'student.section:id,name',
                    'discount:id,amount,type',
                    'academicContext:id,department_id,semester_id',
                    // 'addedBy:id,name',
                ])
                ->where('student_id', $userDetail->id)
                ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                    $query->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                        if ($isStudent) {
                            $q->where('department_id', $departmentId)
                                ->where('school_id', $schoolId);
                        } else {
                            $q->whereIn('department_id', $departmentId)
                                ->whereIn('school_id', $schoolId);
                        }
                    });
                })
                ->get();

            $totalDebt = $transactions->sum('debt_amount');
            $totalCredit = $transactions->sum('credit_amount');

            // $totalGovDiscount = $transactions->sum(function ($item) {
            //     if (!$item->government_discount_percentage) return 0;
            //     return $item->debt_amount * ($item->government_discount_percentage / 100);
            // });

            // $totalRegularDiscount = $transactions->sum(function ($item) {
            //     if (!$item->discount) return 0;

            //     $discount = $item->discount;
            //     return $discount->type === 'fixed'
            //         ? $discount->amount
            //         : ($item->debt_amount * ($discount->amount / 100));
            // });
            $totalGovDiscount = 0;
            $totalRegularDiscount = 0;
            $totalPersonalAmountDiscount = 0;
            $studyFeeDebt = optional($transactions->firstWhere('fee_type_id', FeeTypeEnum::STUDYFEE->value))->debt_amount ?? 0;

            foreach ($transactions as $item) {
                //$debt = $item->debt_amount;
                $debt = $studyFeeDebt;

                // Zindany Syase discount takes full priority
                if (!empty($item->zindany_syase_discount_percentage)) {
                    $totalGovDiscount += $debt * ($item->zindany_syase_discount_percentage / 100);
                    continue; // skip regular discount
                }

                // Shahidana discount has priority over regular and government
                if (!empty($item->shahidana_discount_percentage)) {
                    $totalGovDiscount += $debt * ($item->shahidana_discount_percentage / 100);
                    continue; // skip regular discount
                }

                // Fallback to government discount if available
                if (!empty($item->government_discount_percentage)) {
                    $totalGovDiscount += $debt * ($item->government_discount_percentage / 100);
                }

                // Include regular discount
                if ($item->discount) {
                    $discount = $item->discount;
                    $totalRegularDiscount += $discount->type === 'fixed'
                        ? $discount->amount
                        : ($debt * ($discount->amount / 100));
                }

                // Personal fixed amount discount (nullable)
                $totalPersonalAmountDiscount += $item->personal_discount_amount ?? 0;
            }

            $debtAfterAllDiscounts = $totalDebt - $totalGovDiscount - $totalRegularDiscount - $totalPersonalAmountDiscount;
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
            ->excludeSuperAdmin()
            ->with([
                // 'user:id,name,phone_number,email,role_id',
                'schools:id,name',
                'departments:id,name',
                'status:id,name',
                // 'addedBy:id,name',
                'classSubjects' => function ($query) use ($schoolId) {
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
