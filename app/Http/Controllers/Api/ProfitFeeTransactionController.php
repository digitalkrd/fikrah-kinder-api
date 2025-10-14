<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Rules\UniqueRule;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Models\ProfitFeeTransaction;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ProfitFeeTransactionController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getProfitFeeTransactionFilters($user);

        $profitFeeTransactions = ProfitFeeTransaction::query()
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'feeType:id,name',
                'discount:id,title'
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where(function ($query) use ($search) {
                    $query->where('note', 'like', "%$search%")
                        ->orWhere('id', 'like', "%$search%");
                })
            )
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
            ->when(!empty($filters['semester_id']), function ($query) use ($filters) {
                $query->whereHas('academicContext', function ($q) use ($filters) {
                    $q->where('semester_id', $filters['semester_id']);
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($profitFeeTransactions, 'Profit fee transactions fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('profit_fee_transactions', 'title', $request->user())],
            'semester_id' => 'required|exists:semesters,id',
            'department_id' => 'required|exists:departments,id',
            'fee_type_id' => 'required|exists:fee_types,id',
            'discount_id' => 'nullable|exists:discounts,id',
            'date' => 'required|date',
            'note' => 'nullable|string',
            'debt_amount' => 'required|numeric|min:0',
            'credit_amount' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $data['department_id'])
            ->where('semester_id', $data['semester_id'])
            ->first();

        if (!$academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        $data['academic_context_id'] = $academicContext->id;
        $data['added_by'] = $request->user()->id;

        $profitFeeTransaction = ProfitFeeTransaction::create($data);

        return ApiResponseService::success($profitFeeTransaction, 'Profit fee transaction created successfully');
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getProfitFeeTransactionFilters($user);

        $profitFeeTransaction = ProfitFeeTransaction::query()
            ->with([
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'feeType:id,name',
                'discount:id,title'
            ])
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
            ->findOrFail($id);

        return ApiResponseService::success($profitFeeTransaction, 'Profit fee transaction retrieved successfully');
    }

    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getProfitFeeTransactionFilters($user);

        $profitFeeTransaction = ProfitFeeTransaction::query()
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
            ->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('profit_fee_transactions', 'title', $request->user())->ignore($profitFeeTransaction->id)],
            'fee_type_id' => 'required|exists:fee_types,id',
            'discount_id' => 'nullable|exists:discounts,id',
            'date' => 'required|date',
            'note' => 'nullable|string',
            'debt_amount' => 'required|numeric|min:0',
            'credit_amount' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $profitFeeTransaction->update($validator->validated());

        return ApiResponseService::success($profitFeeTransaction, 'Profit fee transaction updated successfully');
    }

    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getProfitFeeTransactionFilters($user);

        $profitFeeTransaction = ProfitFeeTransaction::query()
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
            ->findOrFail($id);

        $profitFeeTransaction->delete();

        return ApiResponseService::success(null, 'Profit fee transaction deleted successfully');
    }

    private function getProfitFeeTransactionFilters(User $user): array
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
