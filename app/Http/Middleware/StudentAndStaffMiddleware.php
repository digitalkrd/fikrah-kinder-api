<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\Staff;
use App\Models\Student;
use App\Enums\StatusEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Services\StudentService;
use App\Services\ApiResponseService;
use App\Models\ExpectedPaymentPercentage;
use Symfony\Component\HttpFoundation\Response;

class StudentAndStaffMiddleware
{

    // inject it via constructor
    public function __construct(protected StudentService $studentService) {}
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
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

            $balanceData = $this->studentService->getDebtAndCreditBalance($userDetail);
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

            if ($userDetail->has_expected_payment_percentage && $expectedPercentage && $actualPaidPercentage < $expectedPercentage) {
                return ApiResponseService::error([
                    'expected_percentage' => $expectedPercentage,
                    'actual_paid_percentage' => $actualPaidPercentage,
                ], __('trans.payment_behind_schedule'), 401);
            }
        } else {
            
            $userDetail = Staff::query()
                ->excludeSuperAdmin()
                ->where('user_id', $user->id)
                ->where('status_id', StatusEnum::ACTIVE->value)
                ->first();

            if (!$userDetail) {
                return ApiResponseService::error(null, __('trans.account_inactive'), 401);
            }
        }
        return $next($request);
    }
}
