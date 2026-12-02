<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Staff;
use App\Enums\RoleEnum;
use App\Models\Setting;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Models\StaffSalaryTransaction;
use Illuminate\Support\Facades\Validator;

class StaffSalaryTransactionController extends Controller
{
    /**
     * Display a listing of staff salary transactions.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'nullable|exists:staffs,id',
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer|min:1900|max:2100',
            'department_id' => 'nullable|exists:departments,id',
            'school_id' => 'nullable|exists:schools,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $user = $request->user();

        [$isStudent, $departmentId, $schoolId] = $this->getStaffSalaryTransactionFilters($user);

        $transactions = StaffSalaryTransaction::query()
            ->with(['staff', 'addedBy:id,name'])
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereHas('staff', function ($subquery) use ($departmentId, $schoolId) {
                    $subquery->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $subquery->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                });
            })
            ->when($filters['department_id'] ?? null, function ($query) use ($filters) {
                $query->whereHas('staff.departments', function ($q) use ($filters) {
                    $q->where('department_id', $filters['department_id']);
                });
            })
            ->when($filters['school_id'] ?? null, function ($query) use ($filters) {
                $query->whereHas('staff.schools', function ($q) use ($filters) {
                    $q->where('school_id', $filters['school_id']);
                });
            })
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('id', 'like', "%$search%")
                        ->orWhere('contract_salary_type', 'like', "%$search%");
                })
            )
            ->when($filters['staff_id'] ?? null, fn($q) => $q->where('staff_id', $filters['staff_id']))
            ->when($filters['month'] ?? null, fn($q) => $q->where('month', $filters['month']))
            ->when($filters['year'] ?? null, fn($q) => $q->where('year', $filters['year']))
            ->orderByDesc('date')
            ->paginate($perPage);

        return ApiResponseService::success($transactions, 'Staff salary transactions fetched successfully');
    }

    public function getStaffList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'nullable|exists:staffs,id',
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer|min:1900|max:2100',
            'department_id' => 'nullable|exists:departments,id',
            'school_id' => 'nullable|exists:schools,id',
            'employment_type' => 'nullable|string|max:100|in:permanent,contract,lecturer,special_contract,observer',
            'contract_salary_type' => 'nullable|string|in:subject,hour,section',
            'salary_status' => 'nullable|string|in:paid,notpaid'
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStaffSalaryTransactionFilters($user);
        [$currentDepartmentId, $currentSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        // Determine target month/year for previous salary data
        $targetMonth = $filters['month'] ?? now()->month;
        $targetYear = $filters['year'] ?? now()->year;

        if ($targetMonth === 1) {
            $prevMonth = 12;
            $prevYear = $targetYear - 1;
        } else {
            $prevMonth = $targetMonth - 1;
            $prevYear = $targetYear;
        }

        $fromStaffTransaction = true;
        $staffWithTransactions = [];

        if (($filters['salary_status'] ?? null) === 'paid') {
            $fromStaffTransaction = true;
        } else if (($filters['salary_status'] ?? null) === 'notpaid') {
            $fromStaffTransaction = false;

            // Collect staff_ids that already have salary transactions for month/year
            $staffWithTransactions = StaffSalaryTransaction::query()
                ->where('month', $targetMonth)
                ->where('year', $targetYear)
                ->when($filters['staff_id'] ?? null, fn($q) => $q->where('staff_id', $filters['staff_id']))
                ->when($filters['employment_type'] ?? null, fn($q) => $q->whereHas('staff', fn($s) => $s->where('employment_type', $filters['employment_type'])))
                ->when($filters['contract_salary_type'] ?? null, fn($q) => $q->whereHas('staff', fn($s) => $s->where('contract_salary_type', $filters['contract_salary_type'])))
                ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                    $query->whereHas('staff', function ($subquery) use ($departmentId, $schoolId) {
                        $subquery->whereHas('departments', fn($q) => $q->whereIn('department_id', $departmentId));
                        $subquery->whereHas('schools', fn($q) => $q->whereIn('school_id', $schoolId));
                    });
                })
                ->when(
                    $filters['department_id'] ?? null,
                    fn($q) =>
                    $q->whereHas('staff.departments', fn($q) => $q->where('department_id', $filters['department_id']))
                )
                ->when(
                    $filters['school_id'] ?? null,
                    fn($q) =>
                    $q->whereHas('staff.schools', fn($q) => $q->where('school_id', $filters['school_id']))
                )
                ->pluck('staff_id')
                ->toArray();
        }

        $query = StaffSalaryTransaction::query()
            ->with([
                'staff:id,full_name,employment_type,contract_salary_type,has_social_security,total_salary',
                'staff.departments:id,name',
                'staff.schools:id,name'
            ])
            ->where('month', $prevMonth)
            ->where('year', $prevYear)
            ->when($filters['staff_id'] ?? null, fn($q) => $q->where('staff_id', $filters['staff_id']))
            ->when($filters['employment_type'] ?? null, fn($q) => $q->whereHas('staff', fn($s) => $s->where('employment_type', $filters['employment_type'])))
            ->when($filters['contract_salary_type'] ?? null, fn($q) => $q->whereHas('staff', fn($s) => $s->where('contract_salary_type', $filters['contract_salary_type'])))
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereHas('staff', function ($subquery) use ($departmentId, $schoolId) {
                    $subquery->whereHas('departments', fn($q) => $q->whereIn('department_id', $departmentId));
                    $subquery->whereHas('schools', fn($q) => $q->whereIn('school_id', $schoolId));
                });
            })
            ->when(
                $filters['department_id'] ?? null,
                fn($q) =>
                $q->whereHas('staff.departments', fn($q) => $q->where('department_id', $filters['department_id']))
            )
            ->when(
                $filters['school_id'] ?? null,
                fn($q) =>
                $q->whereHas('staff.schools', fn($q) => $q->where('school_id', $filters['school_id']))
            )
            ->when(!empty($staffWithTransactions), fn($q) => $q->whereNotIn('staff_id', $staffWithTransactions));

        // Last month's rows are the template for this month: carry the salary over,
        // not last month's one-off bonus or deduction.
        $staffTransactions = $query->get()->each(function (StaffSalaryTransaction $transaction) {
            $transaction->total_salary = self::salaryBeforeAdjustments($transaction);
            $transaction->added_amount = 0;
            $transaction->subtracted_amount = 0;
        });

        if ($staffTransactions->isEmpty()) {
            $staffQuery = Staff::query()
                ->excludeSuperAdmin()
                ->with([
                    'departments:id,name',
                    'schools:id,name',
                ])
                ->select(
                    'id',
                    'full_name',
                    'basic_salary',
                    'extra_salary',
                    'employment_type',
                    'contract_salary_type',
                    'monthly_working_hour',
                    'total_subjects',
                    'total_sections',
                    'has_social_security',
                    'per_subject_price',
                    'per_section_price',
                    'total_salary',
                )
                ->when($filters['staff_id'] ?? null, fn($q) => $q->where('id', $filters['staff_id']))
                ->when($filters['employment_type'] ?? null, fn($q) => $q->where('employment_type', $filters['employment_type']))
                ->when($filters['contract_salary_type'] ?? null, fn($q) => $q->where('contract_salary_type', $filters['contract_salary_type']))
                ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                    $query->whereHas('departments', fn($q) => $q->whereIn('department_id', $departmentId))
                        ->whereHas('schools', fn($q) => $q->whereIn('school_id', $schoolId));
                })
                ->when($filters['department_id'] ?? null, fn($q) => $q->whereHas('departments', fn($q) => $q->where('department_id', $filters['department_id'])))
                ->when($filters['school_id'] ?? null, fn($q) => $q->whereHas('schools', fn($q) => $q->where('school_id', $filters['school_id'])))
                ->when(!empty($staffWithTransactions), fn($q) => $q->whereNotIn('id', $staffWithTransactions));

            $staffList = $staffQuery->get();

            $socialSecurityPercentage = (float) Setting::where('key', 'social_security_percentage')->where('school_id', $currentSchoolId)->value('value');

            // Map staff to mimic salary transaction structure
            $staffTransactions = $staffList->map(function ($staff) use ($socialSecurityPercentage) {
                $basic = $staff->basic_salary;
                $extra = $staff->extra_salary;
                $added = 0;
                $subtracted = 0;
                $socialPercentage = $staff->has_social_security ? $socialSecurityPercentage : 0;

                // $salaryData = [
                //     'basic_salary' => $basic,
                //     'extra_salary' => $extra,
                //     'added_amount' => $added,
                //     'subtracted_amount' => $subtracted,
                //     'social_security_percentage' => $socialPercentage,
                // ];

                return [
                    'staff_id' => $staff->id,
                    'staff' => $staff,
                    'basic_salary' => $basic,
                    'extra_salary' => $extra,
                    'per_subject_price' => $staff->per_subject_price,
                    'per_section_price' => $staff->per_section_price,
                    'per_hour_price' => $staff->per_hour_price,
                    'per_day_price' => $staff->per_day_price,
                    'social_security_percentage' => $socialPercentage,
                    'contract_salary_type' => $staff->contract_salary_type,
                    'employment_type' => $staff->employment_type,
                    'monthly_working_hour' => $staff->monthly_working_hour,
                    'total_subjects' => $staff->total_subjects,
                    'total_sections' => $staff->total_sections,
                    'total_working_days' => $staff->total_working_days,
                    'contract_salary' => $staff->contract_salary,
                    'added_amount' => $added,
                    'subtracted_amount' => $subtracted,
                    'note' => null,
                    'total_salary' => $staff->total_salary,
                    'month' => now()->month,
                    'year' => now()->year,
                    'date' => now()->format('Y-m-d'),
                    'added_by' => null,
                ];
            });
        }

        return ApiResponseService::success($staffTransactions, 'Filtered staff salary data fetched successfully');
    }



    /**
     * Store a newly created staff salary transaction.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:1900|max:2100',
            'date' => 'required|date',
            'records' => 'required|array|min:1',
            'records.*.staff_id' => 'required|exists:staffs,id',
            'records.*.basic_salary' => 'nullable|numeric',
            'records.*.extra_salary' => 'nullable|numeric',
            'records.*.per_subject_price' => 'nullable|numeric',
            'records.*.per_section_price' => 'nullable|numeric',
            'records.*.per_hour_price' => 'nullable|numeric',
            'records.*.social_security_percentage' => 'nullable|numeric',
            'records.*.contract_salary_type' => 'nullable|string|in:subject,hour,section',
            'records.*.contract_salary' => 'nullable|numeric',
            'records.*.employment_type' => 'nullable|string|max:100|in:permanent,contract,lecturer,special_contract,observer',
            'records.*.monthly_working_hour' => 'nullable|numeric',
            'records.*.total_working_days' => 'nullable|numeric',
            'records.*.total_subjects' => 'nullable|integer',
            'records.*.total_sections' => 'nullable|integer',
            'records.*.added_amount' => 'nullable|numeric',
            'records.*.total_salary' => 'nullable|numeric',
            'records.*.subtracted_amount' => 'nullable|numeric',
            'records.*.note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $commonData = $validator->validated();
        $addedBy = $request->user()->id;
        $createdOrUpdated = [];

        foreach ($commonData['records'] as $record) {
            $data = array_merge($record, [
                'month' => $commonData['month'],
                'year' => $commonData['year'],
                'date' => $commonData['date'],
                'added_by' => $addedBy,
            ]);

            $totalSalary = $data['total_salary'] + $data['added_amount'] - $data['subtracted_amount'];
            $data['total_salary'] = $totalSalary;

            $transaction = StaffSalaryTransaction::updateOrCreate(
                [
                    'staff_id' => $data['staff_id'],
                    'month' => $data['month'],
                    'year' => $data['year'],
                ],
                $data
            );

            $createdOrUpdated[] = $transaction;
        }

        return ApiResponseService::success($createdOrUpdated, 'Staff salary transactions processed successfully');
    }

    public function permanentStaffStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:1900|max:2100',
            'date' => 'required|date',
            'employment_type' => 'required|string|in:permanent',
            'records' => 'required|array|min:1',
            'records.*.staff_id' => 'required|exists:staffs,id',
            'records.*.basic_salary' => 'required|numeric',
            // 'records.*.extra_salary' => 'required|numeric',
            'records.*.social_security_percentage' => 'required|numeric',
            'records.*.employment_type' => 'required|string|in:permanent',
            'records.*.added_amount' => 'nullable|numeric',
            'records.*.total_salary' => 'nullable|numeric',
            'records.*.subtracted_amount' => 'nullable|numeric',
            'records.*.note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $commonData = $validator->validated();
        $addedBy = $request->user()->id;
        $createdOrUpdated = [];

        foreach ($commonData['records'] as $record) {
            $data = array_merge($record, [
                'month' => $commonData['month'],
                'year' => $commonData['year'],
                'date' => $commonData['date'],
                'added_by' => $addedBy,
            ]);

            $socialPercentage = $data['social_security_percentage'];
            $basicSalary = $data['basic_salary'];
            $socialDeduction = ($socialPercentage > 0) ? ($basicSalary * ($socialPercentage / 100)) : 0;

            $totalSalary = $basicSalary + $data['added_amount'] - $data['subtracted_amount'];
            $totalSalary -= $socialDeduction;
            $data['total_salary'] = $totalSalary;

            $transaction = StaffSalaryTransaction::updateOrCreate(
                [
                    'staff_id' => $data['staff_id'],
                    'month' => $data['month'],
                    'year' => $data['year'],
                ],
                $data
            );

            $createdOrUpdated[] = $transaction;
        }

        return ApiResponseService::success($createdOrUpdated, 'Staff salary transaction of permanenet staffs processed successfully');
    }


    /**
     * Display the specified staff salary transaction.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStaffSalaryTransactionFilters($user);

        $transaction = StaffSalaryTransaction::query()
            ->with(['staff', 'addedBy:id,name'])
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereHas('staff', function ($subquery) use ($departmentId, $schoolId) {
                    $subquery->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $subquery->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                });
            })
            ->findOrFail($id);

        return ApiResponseService::success($transaction, 'Staff salary transaction retrieved successfully');
    }

    /**
     * Update the specified staff salary transaction.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStaffSalaryTransactionFilters($user);

        $transaction = StaffSalaryTransaction::query()
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereHas('staff', function ($subquery) use ($departmentId, $schoolId) {
                    $subquery->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $subquery->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                });
            })
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer|min:1900|max:2100',
            'date' => 'nullable|date',
            'basic_salary' => 'nullable|numeric',
            'extra_salary' => 'nullable|numeric',
            'per_subject_price' => 'nullable|numeric',
            'per_section_price' => 'nullable|numeric',
            'per_hour_price' => 'nullable|numeric',
            'social_security_percentage' => 'nullable|numeric',
            'contract_salary_type' => 'nullable|string|in:subject,hour,section',
            'contract_salary' => 'nullable|numeric',
            'employment_type' => 'nullable|string|max:100|in:permanent,contract,lecturer,special_contract,observer',
            'monthly_working_hour' => 'nullable|numeric',
            'total_working_days' => 'nullable|numeric',
            'total_subjects' => 'nullable|integer',
            'total_sections' => 'nullable|integer',
            'added_amount' => 'nullable|numeric',
            'total_salary' => 'nullable|numeric',
            'subtracted_amount' => 'nullable|numeric',
            'note' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        // The stored total already includes the old added/subtracted amounts. Start from the
        // salary before adjustments so edits replace them instead of stacking on top.
        $data['total_salary'] = self::salaryBeforeAdjustments($transaction)
            + (float) ($data['added_amount'] ?? $transaction->added_amount ?? 0)
            - (float) ($data['subtracted_amount'] ?? $transaction->subtracted_amount ?? 0);

        $transaction->update($data);

        return ApiResponseService::success($transaction->fresh(), 'Staff salary transaction updated successfully');
    }

    /**
     * Remove the specified staff salary transaction.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStaffSalaryTransactionFilters($user);

        $transaction = StaffSalaryTransaction::query()
            ->when($departmentId && $schoolId, function ($query) use ($departmentId, $schoolId) {
                $query->whereHas('staff', function ($subquery) use ($departmentId, $schoolId) {
                    $subquery->whereHas('departments', function ($q) use ($departmentId) {
                        $q->whereIn('department_id', $departmentId);
                    });
                    $subquery->whereHas('schools', function ($q) use ($schoolId) {
                        $q->whereIn('school_id', $schoolId);
                    });
                });
            })
            ->findOrFail($id);
        $transaction->delete();

        return ApiResponseService::success(null, 'Staff salary transaction deleted successfully');
    }

    /** A saved salary row's total without its bonus (added) and deduction (subtracted). */
    public static function salaryBeforeAdjustments(StaffSalaryTransaction $transaction): float
    {
        return (float) $transaction->total_salary
            - (float) ($transaction->added_amount ?? 0)
            + (float) ($transaction->subtracted_amount ?? 0);
    }

    private function calculateTotalSalary(array $data): float
    {
        $basic = floatval($data['basic_salary'] ?? 0);
        $extra = floatval($data['extra_salary'] ?? 0);
        $added = floatval($data['added_amount'] ?? 0);
        $subtracted = floatval($data['subtracted_amount'] ?? 0);
        $socialPercentage = floatval($data['social_security_percentage'] ?? 0);

        // Calculate social security amount
        $socialDeduction = ($socialPercentage > 0) ? ($basic * ($socialPercentage / 100)) : 0;

        return ($basic - $socialDeduction) + $extra + $added - $subtracted;
    }



    private function getStaffSalaryTransactionFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $isStudent = false;
            [$departmentId, $schoolId] = UtilityHelper::staffScope($user);
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}
