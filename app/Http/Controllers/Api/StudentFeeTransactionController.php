<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Helpers\StudentHistoryScope;

use Carbon\Carbon;
use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Models\Discount;
use App\Enums\FeeTypeEnum;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use App\Models\StudentFeeTransaction;
use Illuminate\Support\Facades\Validator;

class StudentFeeTransactionController extends Controller
{
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|exists:semesters,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'department_id' => 'nullable|exists:departments,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'accountant_user_ids' => 'nullable|array',
            'accountant_user_ids.*' => 'exists:users,id',
            'student_ids' => 'nullable|array',
            'student_ids.*' => 'exists:students,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $transactions = StudentFeeTransaction::query()
            ->with([
                'student:id,full_name,current_school_class_id,current_section_id',
                'student.schoolClass:id,name',
                'student.section:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.academicYear:id,title',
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
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user))
            ->when(!empty($filters['academic_year_id']), fn ($query) => $query->whereHas('academicContext', fn ($context) => $context->where('academic_year_id', $filters['academic_year_id'])))
            ->whereBetween('date', [
                Carbon::parse($filters['start_date'])->startOfDay(),
                Carbon::parse($filters['end_date'])->endOfDay(),
            ])
            ->when(!empty($filters['accountant_user_ids']), function ($query) use ($filters) {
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
            ->when(!empty($filters['student_ids']), function ($query) use ($filters) {
                $query->whereIn('student_id', $filters['student_ids']);
            })
            // <-- Add this to exclude discount_id not null with debt_amount <= 0
            ->where(function ($q) {
                $q->whereNull('discount_id')
                    ->orWhere('debt_amount', '>', 0);
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($transactions, 'Student fee transactions fetched successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:students,id',
            'academic_year_id' => 'nullable|integer|exists:academic_years,id',
            // 'semester_id' => 'required|exists:semesters,id',
            // 'department_id' => 'required|exists:departments,id',
            'fee_type_id' => 'required|exists:fee_types,id',
            // 'discount_id' => 'nullable|exists:discounts,id',
            'personal_discount_amount' => 'nullable|numeric|min:0',
            'date' => 'required|date',
            'note' => 'nullable|string',
            'debt_amount' => 'required|numeric|min:0',
            'credit_amount' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        if ($data['debt_amount'] > 0 && $data['credit_amount'] > 0) {
            return ApiResponseService::validation([
                'debt_amount' => [__('trans.debt_and_credit_are_passed_together')],
            ], __('trans.validation_failed'));
        }

        $student = Student::where('id', $data['student_id'])->first();

        $department = Department::select('school_id', 'academic_year_id')->find($student->department_id);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $student->department_id)
            ->where('school_class_id', $student->current_school_class_id)
            ->where('section_id', $student->current_section_id)
            // ->where('semester_id', $data['semester_id'])
            ->first();

        if (! empty($data['academic_year_id']) && (int) $data['academic_year_id'] !== (int) $department->academic_year_id) {
            if ((float) $data['debt_amount'] !== 0.0 || (float) $data['credit_amount'] <= 0.0
                || (float) ($data['personal_discount_amount'] ?? 0) !== 0.0) {
                return ApiResponseService::error(null, 'Only a payment can be added to a previous academic year.', 422);
            }
            $previousCharge = StudentFeeTransaction::where('student_id', $student->id)
                ->tap(fn ($query) => StudentHistoryScope::apply($query, $request->user()))
                ->where('fee_type_id', $data['fee_type_id'])->where('debt_amount', '>', 0)
                ->whereHas('academicContext', fn ($query) => $query
                    ->where('school_id', $student->school_id)
                    ->where('academic_year_id', $data['academic_year_id']))
                ->first();
            if (! $previousCharge) {
                return ApiResponseService::error(null, 'No charge exists for this student, fee type and academic year.', 422);
            }
            $academicContext = $previousCharge->academicContext;
        }
        if (! $academicContext) {
            return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
        }

        unset($data['academic_year_id']);

        $data['academic_context_id'] = $academicContext->id;
        $data['added_by'] = $request->user()->id;

        // fetch all discounts for this school + academic year + department + (student/class specific)
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        $discounts = collect();

        if ($data['fee_type_id'] == FeeTypeEnum::STUDYFEE->value && (float) $data['debt_amount'] > 0) {
            $discounts = Discount::query()
                ->tap(fn ($query) => AcademicYearScope::apply($query, $academicContext->academic_year_id))
                ->with([
                    'academicContext',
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
                ->where(function ($q) use ($student) {
                    $q->whereNull('student_id')
                        ->orWhere('student_id', $student->id);
                })
                ->where(function ($q) use ($student) {
                    $q->whereNull('school_class_id')
                        ->orWhere('school_class_id', $student->current_school_class_id);
                })
                ->where('is_hidden', 0)
                ->get();
        }

        $transactions = [];
        $applied = false;
        foreach ($discounts as $discount) {
            // Skip if already applied for this student + context + discount
            $exists = StudentFeeTransaction::where('student_id', $student->id)
                ->where('academic_context_id', $academicContext->id)
                ->where('discount_id', $discount->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $transactionData = $data;
            $transactionData['discount_id'] = $discount->id;

            if (! $applied) {
                // first discount gets actual amounts
                $applied = true;
            } else {
                // all others zeroed out
                $transactionData['debt_amount'] = 0;
                $transactionData['credit_amount'] = 0;
                $transactionData['personal_discount_amount'] = 0;
            }

            $transactions[] = StudentFeeTransaction::create($transactionData);
        }

        if (empty($transactions)) {
            $transactions[] = StudentFeeTransaction::create($data);
        }

        $transactionIds = collect($transactions)->pluck('id');

        $transactionsWithRelations = StudentFeeTransaction::query()
            ->with([
                'student:id,full_name,current_school_class_id,current_section_id',
                'student.schoolClass:id,name',
                'student.section:id,name',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'feeType:id,name',
                'discount:id,title',
            ])
            ->whereIn('id', $transactionIds)
            ->get();

        return ApiResponseService::success($transactionsWithRelations, 'Student fee transaction created successfully');
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $transaction = StudentFeeTransaction::query()
            ->with([
                'student:id,full_name,is_zindany_syase,is_shahidana,has_clothing,has_student_identity,has_first_semester_food,has_second_semester_food,has_book,current_school_class_id,current_section_id',
                'student.schoolClass:id,name',
                'student.section:id,name',
                'academicContext.schoolClass:id,name',
                'academicContext.section:id,name',
                'academicContext.academicYear:id,title',
                'academicContext.department:id,name',
                'academicContext.semester:id,name',
                'addedBy:id,name',
                'feeType:id,name',
                'discount:id,title'
            ])
            ->tap(fn ($query) => StudentHistoryScope::apply($query, $user))
            ->findOrFail($id);

        return ApiResponseService::success($transaction, 'Student fee transaction retrieved successfully');
    }

    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $transaction = StudentFeeTransaction::query()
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
            'fee_type_id' => 'required|exists:fee_types,id',
            // 'discount_id' => 'nullable|exists:discounts,id',
            'personal_discount_amount' => 'nullable|numeric|min:0',
            'date' => 'required|date',
            'note' => 'nullable|string',
            'debt_amount' => 'required|numeric|min:0',
            'credit_amount' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        if ($data['debt_amount'] > 0 && $data['credit_amount'] > 0) {
            return ApiResponseService::validation([
                'debt_amount' => [__('trans.debt_and_credit_are_passed_together')]
            ], __('trans.validation_failed'));
        }

        $transaction->update($data);

        return ApiResponseService::success($transaction, 'Student fee transaction updated successfully');
    }

    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFeeTransactionFilters($user);

        $transaction = StudentFeeTransaction::query()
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

        $transaction->delete();

        return ApiResponseService::success(null, 'Student fee transaction deleted successfully');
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
