<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Enums\RoleEnum;
use App\Models\Expense;
use App\Rules\UniqueRule;
use App\Models\Department;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use Illuminate\Validation\Rule;
use App\Helpers\FileUploadHelper;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Validator;

class ExpenseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'expense_type_id' => 'nullable|exists:expense_types,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $filters = $validator->validated();
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getExpenseFilters($user);
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $expenses = Expense::query()
            ->with([
                'academicContext.department:id,name',
                'academicContext.academicYear:id,title',
                'expenseType:id,name',
                'addedBy:id,name',
                'school:id,name',
            ])
            ->when(
                $search,
                fn($q) =>
                $q->where('id', 'like', "%$search%")
                    ->orWhere('title', 'like', "%$search%")
            )
            ->when(!empty($filters['expense_type_id']), fn($q) => $q->where('expense_type_id', $filters['expense_type_id']))
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereNull('school_id')
                    ->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                        if ($isStudent) {
                            $q->where('department_id', $departmentId)
                                ->where('school_id', $schoolId);
                        } else {
                            $q->whereIn('department_id', $departmentId)
                                ->whereIn('school_id', $schoolId);
                        }
                    });
            })
            ->when($userSchoolId, function ($query) use ($userSchoolId) {
                $query->whereNotNull('school_id')
                    ->where('school_id', $userSchoolId);
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($expenses, 'Expenses fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('expenses', 'title', $request->user())],
            'amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'expense_type_id' => 'required|exists:expense_types,id',
            'department_id' => 'nullable|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $data = $validator->validated();

        $academicContext = null;
        $expenseSchoolId = null;

        if (!empty($data['department_id'])) {

            $department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

            // $academicContext = AcademicContext::create([
            //     'semester_id' => $data['semester_id'],
            //     'department_id' => $data['department_id'],
            //     'school_id' => $department->school_id,
            //     'academic_year_id' => $department->academic_year_id,
            // ]);

            $academicContext = AcademicContext::query()
                ->where('school_id', $department->school_id)
                ->where('academic_year_id', $department->academic_year_id)
                ->where('department_id', $data['department_id'])
                ->first();

            if (!$academicContext) {
                return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
            }
        } else {
            $expenseSchoolId = $schoolId;
        }

        $attachment = $data['attachment'] ?? null;

        $data = Arr::except($data, ['department_id', 'attachment']);
        $data['added_by'] = $request->user()->id;
        $data['academic_context_id'] = $academicContext?->id;
        $data['school_id'] = $expenseSchoolId;

        $expense = Expense::create($data);
        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'expenses/attachments',
                $request->user()->id,
                'App\Models\Expense',
                $expense->id,
            );
        }

        return ApiResponseService::success([
            'expense' => $expense,
            'attachment' => $uploadedAttachment,
        ], 'Expense created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getExpenseFilters($user);
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $expense = Expense::query()
            ->with([
                'academicContext.academicYear:id,title',
                'academicContext.school:id,name',
                'academicContext.department:id,name',
                'addedBy:id,name',
                'expenseType:id,name',
                'attachment'
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereNull('school_id')
                    ->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                        if ($isStudent) {
                            $q->where('department_id', $departmentId)
                                ->where('school_id', $schoolId);
                        } else {
                            $q->whereIn('department_id', $departmentId)
                                ->whereIn('school_id', $schoolId);
                        }
                    });
            })
            ->when($userSchoolId, function ($query) use ($userSchoolId) {
                $query->whereNotNull('school_id')
                    ->where('school_id', $userSchoolId);
            })
            ->findOrFail($id);

        return ApiResponseService::success($expense, 'Expense retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getExpenseFilters($user);
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $expense = Expense::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereNull('school_id')
                    ->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                        if ($isStudent) {
                            $q->where('department_id', $departmentId)
                                ->where('school_id', $schoolId);
                        } else {
                            $q->whereIn('department_id', $departmentId)
                                ->whereIn('school_id', $schoolId);
                        }
                    });
            })
            ->when($userSchoolId, function ($query) use ($userSchoolId) {
                $query->whereNotNull('school_id')
                    ->where('school_id', $userSchoolId);
            })->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255', UniqueRule::for('expenses', 'title', $request->user())->ignore($expense->id)],
            'amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'attachment' => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:5120',
            'expense_type_id' => 'required|exists:expense_types,id',
            // 'semester_id' => 'required|exists:semesters,id',
            // 'department_id' => 'required|exists:departments,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        //$department = Department::select('school_id', 'academic_year_id')->find($data['department_id']);

        // AcademicContext::query()
        //     ->where('id', $expense->academic_context_id)
        //     ->update([
        //         'school_id' => $department->school_id,
        //         'academic_year_id' => $department->academic_year_id,
        //         'department_id' => $data['department_id'],
        //         'semester_id' => $data['semester_id'],
        //     ]);

        $attachment = $data['attachment'] ?? null;
        $existingFile = $expense?->attachment->file_path;

        //$data = Arr::except($data, ['semester_id', 'department_id', 'attachment']);
        $data = Arr::except($data, ['attachment']);
        $expense->update($data);

        $uploadedAttachment = null;

        if ($attachment) {
            $uploadedAttachment = FileUploadHelper::uploadAttachment(
                $attachment,
                'expenses/attachments',
                $request->user()->id,
                'App\Models\Expense',
                $expense->id,
                $existingFile
            );
        }

        return ApiResponseService::success([
            'expense' => $expense->fresh(),
            'attachment' => $uploadedAttachment,
        ], 'Expense updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent,  $departmentId, $schoolId] = $this->getExpenseFilters($user);
        [$userDepartmentId, $userSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $expense = Expense::query()
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                $query->whereNull('school_id')
                    ->whereHas('academicContext', function ($q) use ($isStudent, $departmentId, $schoolId) {
                        if ($isStudent) {
                            $q->where('department_id', $departmentId)
                                ->where('school_id', $schoolId);
                        } else {
                            $q->whereIn('department_id', $departmentId)
                                ->whereIn('school_id', $schoolId);
                        }
                    });
            })
            ->when($userSchoolId, function ($query) use ($userSchoolId) {
                $query->whereNotNull('school_id')
                    ->where('school_id', $userSchoolId);
            })->findOrFail($id);

        $expense->delete();

        return ApiResponseService::success(null, 'Expense deleted successfully');
    }

    private function getExpenseFilters(User $user): array
    {
        $isStudent = UtilityHelper::isStudent($user);

        if ($isStudent) {
            $isStudent = true;
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $isStudent = false;
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }

        return [$isStudent, $departmentId, $schoolId];
    }
}