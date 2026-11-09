<?php

namespace App\Http\Controllers\Api;

use App\Helpers\StudentHistoryScope;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Enums\FeeTypeEnum;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Models\StudentFeeTransaction;
use Illuminate\Support\Facades\Validator;

class StudentFeeTransactionReportController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'student_ids' => 'nullable|array',
            'student_ids.*' => 'exists:students,id',
            'department_id' => 'nullable|exists:departments,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $transactions = StudentFeeTransaction::query()
            // ->select(
            //     'student_id',
            //     DB::raw('SUM(debt_amount) as total_debt'),
            //     DB::raw('SUM(credit_amount) as total_credit'),
            //     DB::raw('SUM(debt_amount - credit_amount) as remaining_balance')
            // )
            ->with([
                'student:id,full_name,current_school_class_id,current_section_id',
                'student.schoolClass:id,name',
                'student.section:id,name',
                'discount:id,amount,type',
                'academicContext:id,school_id,department_id,semester_id,academic_year_id,school_class_id,section_id',
                'academicContext.academicYear:id,title',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                // 'addedBy:id,name',
            ])
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user))
            ->whereBetween('date', [
                Carbon::parse($filters['start_date'])->startOfDay(),
                Carbon::parse($filters['end_date'])->endOfDay(),
            ])
            ->when(!empty($filters['student_ids']), function ($query) use ($filters) {
                $query->whereIn('student_id', $filters['student_ids']);
            })
            ->when(!empty($filters['department_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('department_id', $filters['department_id']);
                });
            })
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('semester_id', $filters['semester_id']);
                });
            })
            ->when(!empty($filters['academic_year_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('academic_year_id', $filters['academic_year_id']);
                });
            })
            // ->groupBy('student_id')
            // ->orderBy('student_id')
            ->get();

        $grouped = $transactions->groupBy('student_id')->map(function ($items, $studentId) {
            $student = optional($items->first()->student);
            $academicContext = optional($items->first()->academicContext);


            $summary = app(\App\Services\StudentService::class)->summarizeFeeTransactions($items);
            $totalDebt = $summary['total_debt_before_any_discount'];
            $totalRegularDiscount = $summary['total_regular_discount'];
            $totalGovDiscount = $summary['government_discount'];
            $totalPersonalAmountDiscount = $summary['personal_amount_discount'];
            $totalDebtAfterRegularDiscount = $summary['total_debt_after_regular_discount'];
            $debtAfterGovDiscount = $summary['total_debt_after_gov_discount'];
            $totalDebtAfterPersonalAmountDiscount = $summary['total_debt_after_personal_amount_discount'];
            $debtAfterAllDiscounts = $summary['total_debt_after_all_discounts'];
            $totalCredit = $summary['total_credit'];
            $remainingBalance = $summary['remaining_balance'];

            return [
                'student_id' => $studentId,
                'full_name' => $student->full_name,
                'school_class_name' => $items->pluck('academicContext.school_class_id')->unique()->count() === 1 ? $academicContext->schoolClass?->name : null,
                'section_name' => $items->pluck('academicContext.section_id')->unique()->count() === 1 ? $academicContext->section?->name : null,
                'academic_year_title' => $items->pluck('academicContext.academic_year_id')->unique()->count() === 1 ? $academicContext?->academicYear?->title : null,
                'total_debt_before_any_discount' => $totalDebt,
                'total_regular_discount' => $totalRegularDiscount,
                'government_discount' => $totalGovDiscount,
                'personal_amount_discount' => $totalPersonalAmountDiscount,
                'total_debt_after_regular_discount' => $totalDebtAfterRegularDiscount,
                'total_debt_after_gov_discount' => $debtAfterGovDiscount,
                'total_debt_after_personal_amount_discount' => $totalDebtAfterPersonalAmountDiscount,
                'total_debt_after_all_discounts' => $debtAfterAllDiscounts,
                'total_credit' => $totalCredit,
                'remaining_balance' => $remainingBalance,
            ];
        })->values();

        return ApiResponseService::success($grouped, 'Student fee balances fetched successfully');
    }


    public function show(Request $request, string $studentId)
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'academic_year_id' => 'nullable|exists:academic_years,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $query = StudentFeeTransaction::query()
            ->where('student_id', $studentId)
            ->with([
                'feeType:id,name',
                'discount:id,title,amount,type',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'academicContext.academicYear:id,title',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
            ])
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user))
            ->when(!empty($filters['academic_year_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('academic_year_id', $filters['academic_year_id']);
                });
            });

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $query->whereBetween('date', [
                Carbon::parse($filters['start_date'])->startOfDay(),
                Carbon::parse($filters['end_date'])->endOfDay(),
            ]);
        }

        $transactions = $query->orderByDesc('date')->get();

        $remaining = app(\App\Services\StudentService::class)->summarizeFeeTransactions($transactions);

        return ApiResponseService::success([
            'transactions' => $transactions,
            'balance_summary' => $remaining
        ], 'Student transaction details fetched successfully');
    }


      public function getPerAccountantReport(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'accountant_user_ids' => 'nullable|array',
            'accountant_user_ids.*' => 'exists:users,id',
            'department_id' => 'nullable|exists:departments,id',
            'semester_id' => 'nullable|exists:semesters,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $transactions = StudentFeeTransaction::query()
            // ->select(
            //     'student_id',
            //     DB::raw('SUM(debt_amount) as total_debt'),
            //     DB::raw('SUM(credit_amount) as total_credit'),
            //     DB::raw('SUM(debt_amount - credit_amount) as remaining_balance')
            // )
            ->with([
                // 'student:id,full_name,current_school_class_id,current_section_id',
                // 'student.schoolClass:id,name',
                // 'student.section:id,name',
                'discount:id,amount,type',
                'academicContext:id,school_id,department_id,semester_id,academic_year_id,school_class_id,section_id',
                'academicContext.academicYear:id,title',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'addedBy:id,name',
            ])
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user))
            ->whereBetween('date', [
                Carbon::parse($filters['start_date'])->startOfDay(),
                Carbon::parse($filters['end_date'])->endOfDay(),
            ])
            ->when(!empty($filters['accountant_user_ids']), function ($query) use ($filters) {
                // map accountant_user_ids → user_ids since added_by refers to users
                // $userIds = Staff::whereIn('id', $filters['accountant_user_ids'])->pluck('user_id');
                // $query->whereIn('added_by', $userIds);
                $query->whereIn('added_by', $filters['accountant_user_ids']);
            })
            ->when(!empty($filters['department_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('department_id', $filters['department_id']);
                });
            })
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('semester_id', $filters['semester_id']);
                });
            })
            ->when(!empty($filters['academic_year_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('academic_year_id', $filters['academic_year_id']);
                });
            })
            // ->groupBy('student_id')
            // ->orderBy('student_id')
            ->get();
        // Group by added_by (user_id), then join back to staff
        $grouped = $transactions->groupBy('added_by')->map(function ($items, $userId) {
            $staff = Staff::where('user_id', $userId)->first();
            $academicContext = optional($items->first()->academicContext);


            $summary = app(\App\Services\StudentService::class)->summarizeFeeTransactions($items);
            $totalDebt = $summary['total_debt_before_any_discount'];
            $totalRegularDiscount = $summary['total_regular_discount'];
            $totalGovDiscount = $summary['government_discount'];
            $totalPersonalAmountDiscount = $summary['personal_amount_discount'];
            $totalDebtAfterRegularDiscount = $summary['total_debt_after_regular_discount'];
            $debtAfterGovDiscount = $summary['total_debt_after_gov_discount'];
            $totalDebtAfterPersonalAmountDiscount = $summary['total_debt_after_personal_amount_discount'];
            $debtAfterAllDiscounts = $summary['total_debt_after_all_discounts'];
            $totalCredit = $summary['total_credit'];
            $remainingBalance = $summary['remaining_balance'];
            $collectedCash = $remainingBalance;

            return [
                'staff_id' => $staff?->id,
                'staff_full_name' => $staff?->full_name,
                'staff_user_id' => $staff?->user_id,
                'academic_year_title' => $items->pluck('academicContext.academic_year_id')->unique()->count() === 1 ? $academicContext?->academicYear?->title : null,
                'total_debt_before_any_discount' => $totalDebt,
                'total_regular_discount' => $totalRegularDiscount,
                'government_discount' => $totalGovDiscount,
                'personal_amount_discount' => $totalPersonalAmountDiscount,
                'total_debt_after_regular_discount' => $totalDebtAfterRegularDiscount,
                'total_debt_after_gov_discount' => $debtAfterGovDiscount,
                'total_debt_after_personal_amount_discount' => $totalDebtAfterPersonalAmountDiscount,
                'total_debt_after_all_discounts' => $debtAfterAllDiscounts,
                'total_credit' => $totalCredit,
                'collected_cash' => $collectedCash,
            ];
        })->values();

        return ApiResponseService::success($grouped, 'Accountant fee balances fetched successfully');
    }

    private function getStudentFeeTransactionFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
