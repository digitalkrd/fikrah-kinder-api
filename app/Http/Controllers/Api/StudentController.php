<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Enums\DiscountEnum;
use App\Enums\FeeTypeEnum;
use App\Enums\RoleEnum;
use App\Enums\StaffTypeEnum;
use App\Enums\StatusEnum;
use App\Exports\StudentsExport;
use App\Helpers\FileUploadHelper;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Models\AcademicContext;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\Discount;
use App\Models\School;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentFeeTransaction;
use App\Models\User;
use App\Services\ActionLogService;
use App\Services\ApiResponseService;
use App\Services\StudentService;
use App\Services\AcademicYearTuitionService;
use App\Validators\StudentValidator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class StudentController extends Controller
{

    public function __construct(
        protected StudentService $studentService,
        protected ActionLogService $actionLogService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
            'school_class_id' => 'nullable:exists:school_classes,id',
            'section_id' => 'nullable:exists:sections,id',
            'status_id' => 'nullable:exists:statuses,id',
        ]);

        $perPage = $request->get('per_page', 10);
        $search = $request->get('search');
        $locale = app()->getLocale();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFilters($user);
        $filters = $validator->validated();

        $students = Student::query()
            ->with([
                'user:id,name,email,phone_number,role_id',
                // 'guardian:id,full_name,job,kinship',
                'schoolClass:id,name',
                'section:id,name',
                'school:id,name',
                'department:id,name',
                'addedBy:id,name',
                'status:id,name',
            ])
            ->when($search, function ($q) use ($search, $locale) {
                $q->where(function ($inner) use ($search, $locale) {
                    $inner->where('id', 'like', "%$search%")
                        ->orWhere('student_code', 'like', "%$search%")
                        //->orWhereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]);
                        //->orWhereRaw("full_name::text ILIKE ?", ["%$search%"]);
                        ->orWhereRaw("
                            LOWER(full_name->>'en') ILIKE LOWER(?)
                            OR LOWER(full_name->>'ar') ILIKE LOWER(?)
                            OR LOWER(full_name->>'ckb') ILIKE LOWER(?)
                        ", ["%$search%", "%$search%", "%$search%"]);
                });
            })
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $filters) {
                if (!empty($filters['department_id'])) {
                    if ($isStudent) {
                        $query->where('department_id', $filters['department_id'])
                            ->where('school_id', $schoolId);
                    } else {
                        $query->where('department_id', $filters['department_id'])
                            ->whereIn('school_id', $schoolId);
                    }
                } else {
                    if ($isStudent) {
                        $query->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $query->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->when(!empty($filters['department_id']), fn($q) => $q->where('department_id', $filters['department_id']))
            ->when(!empty($filters['school_class_id']), fn($q) => $q->where('current_school_class_id', $filters['school_class_id']))
            ->when(!empty($filters['section_id']), fn($q) => $q->where('current_section_id', $filters['section_id']))
            ->when(!empty($filters['status_id']), fn($q) => $q->where('status_id', $filters['status_id']))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return ApiResponseService::success($students, 'Students fetched successfully');
    }

    public function getStudentList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'department_id' => 'nullable|exists:departments,id',
            'school_class_id' => 'nullable:exists:school_classes,id',
            'section_id' => 'nullable:exists:sections,id',
            'status_id' => 'nullable:exists:statuses,id',
        ]);

        $search = $request->get('search');
        $locale = app()->getLocale();
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFilters($user);
        $filters = $validator->validated();

        $students = Student::query()
            ->select(
                'id',
                'user_id',
                'full_name',
                'student_code',
                'current_school_class_id',
                'current_section_id',
                'department_id',
                'school_id',
                'gender',
                'status_id'
            )
            ->with([
                'user:id,name,email,phone_number,role_id',
                // 'guardian:id,full_name,job,kinship',
                'schoolClass:id,name',
                'section:id,name',
                'school:id,name',
                'department:id,name',
                'status:id,name',
            ])
            ->when($search, function ($q) use ($search, $locale) {
                $q->where(function ($inner) use ($search, $locale) {
                    $inner->where('id', 'like', "%$search%")
                        ->orWhere('student_code', 'like', "%$search%")
                        //->orWhereRaw("full_name->> ? ILIKE ?", [$locale, "%$search%"]);
                        //->orWhereRaw("full_name::text ILIKE ?", ["%$search%"]);
                        ->orWhereRaw("
                            LOWER(full_name->>'en') ILIKE LOWER(?)
                            OR LOWER(full_name->>'ar') ILIKE LOWER(?)
                            OR LOWER(full_name->>'ckb') ILIKE LOWER(?)
                        ", ["%$search%", "%$search%", "%$search%"]);
                });
            })
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId, $filters) {
                if (!empty($filters['department_id'])) {
                    if ($isStudent) {
                        $query->where('department_id', $filters['department_id'])
                            ->where('school_id', $schoolId);
                    } else {
                        $query->where('department_id', $filters['department_id'])
                            ->whereIn('school_id', $schoolId);
                    }
                } else {
                    if ($isStudent) {
                        $query->where('department_id', $departmentId)
                            ->where('school_id', $schoolId);
                    } else {
                        $query->whereIn('department_id', $departmentId)
                            ->whereIn('school_id', $schoolId);
                    }
                }
            })
            ->where('status_id', StatusEnum::ACTIVE->value)
            ->when(!empty($filters['department_id']), fn($q) => $q->where('department_id', $filters['department_id']))
            ->when(!empty($filters['school_class_id']), fn($q) => $q->where('current_school_class_id', $filters['school_class_id']))
            ->when(!empty($filters['section_id']), fn($q) => $q->where('current_section_id', $filters['section_id']))
            ->when(!empty($filters['status_id']), fn($q) => $q->where('status_id', $filters['status_id']))
            ->orderByDesc('created_at')
            ->get();

        return ApiResponseService::success($students, 'Student list fetched successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), StudentValidator::storeStudentRules());

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();
        $authUser = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($authUser);

        DB::beginTransaction();

        try {
            // 1. Create user
            $schoolName = School::where('id', $data['school_id'])->value('name');
            // $schoolAbbreviation = strtoupper(Str::slug($schoolName, ''));
            // $randomNumber = random_int(100000, 999999);
            // $data['student_code'] = $schoolAbbreviation . $randomNumber;
            // Generate abbreviation from the school name (e.g. "Green Valley School" → "GVS")
            $words = explode(' ', $schoolName);
            $abbreviation = strtoupper(collect($words)->map(fn($word) => $word[0])->join(''));
            $randomNumber = random_int(100000, 999999);
            $studentCode = $abbreviation . $randomNumber;

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone_number' => $data['phone_number'] ?? null,
                'role_id' => $data['role_id'],
                'password' => Hash::make($data['password']),
                'plain_password' => $data['password'],
                'code' => $studentCode,
            ]);

            $attachments = $data['attachments'] ?? [];
            $certificateAttachment = $data['certificate_attachment'] ?? null;

            $data = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'attachments', 'certificate_attachment']);
            $data['user_id'] = $user->id;
            $data['added_by'] = $request->user()->id;

            $data['student_code'] = $studentCode;
            if (empty($data['full_name']['en'])) {
                $data['full_name']['en'] = $data['full_name']['ckb'];
            }
            if (empty($data['full_name']['ar'])) {
                $data['full_name']['ar'] = $data['full_name']['ckb'];
            }

            if (empty($data['shift_id'])) {
                $data['shift_id'] = Shift::where('school_id', $data['school_id'])->value('id');
            }
            // 2. Create student
            $student = Student::create($data);

            $uploadedAttachments = [];
            $uploadedCertificateAttachment = null;

            // 3. Upload attachments
            if (!empty($attachments)) {
                $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                    $attachments,
                    'students/attachments',
                    $request->user()->id,
                    'App\Models\Student',
                    $student->id,
                );
            }

            if ($certificateAttachment) {
                $uploadedCertificateAttachment = FileUploadHelper::uploadAttachment(
                    $certificateAttachment,
                    'students/certificates',
                    $request->user()->id,
                    'App\Models\Student',
                    $student->id,
                );
            }

            // 4. Assign to class
            $studentsToAssign = [
                [
                    'student_id' => $student->id,
                    'school_class_id' => $data['current_school_class_id'],
                    'section_id' => $data['current_section_id'],
                ]
            ];

            $this->studentService->assignStudentsToClasses(
                $studentsToAssign,
                [],
                $request->user()->id
            );

            // 5. Auto-create student fee transactions
            $department = Department::select('school_id', 'academic_year_id')->find($student->department_id);

            $academicContext = AcademicContext::query()
                ->where('school_id', $department->school_id)
                ->where('academic_year_id', $department->academic_year_id)
                ->where('department_id', $student->department_id)
                ->where('school_class_id', $student->current_school_class_id)
                ->where('section_id', $student->current_section_id)
                ->first();

            if ($academicContext) {
                $userId = $request->user()->id;
                $now = now()->toDateTimeString();
                $tuitionFee = $this->getTuitionFee($student);

                if (is_null($tuitionFee)) {
                    return ApiResponseService::error([], __('trans.departmnet_school_class_price_not_available'), 400);
                }
                $feeTypes = [
                    FeeTypeEnum::STUDYFEE->value => $tuitionFee,
                    FeeTypeEnum::FIRSTSEMESTERFOOD->value => $data['has_first_semester_food'] ? Setting::where('key', 'first_semester_food_fee')->where('school_id', $schoolId)->value('value') : null,
                    FeeTypeEnum::BOOK->value => $data['has_book'] ? Setting::where('key', 'book_fee')->where('school_id', $schoolId)->value('value') : null,
                    FeeTypeEnum::CLOTHING->value => $data['has_clothing'] ? Setting::where('key', 'clothing_fee')->where('school_id', $schoolId)->value('value') : null,
                    FeeTypeEnum::STUDENTIDENTITY->value => $data['has_student_identity'] ? Setting::where('key', 'student_identity_fee')->where('school_id', $schoolId)->value('value') : null,
                    FeeTypeEnum::SECONDSEMESTERFOOD->value => $data['has_second_semester_food'] ? Setting::where('key', 'second_semester_food_fee')->where('school_id', $schoolId)->value('value') : null,
                ];

                foreach ($feeTypes as $id => $amount) {
                    if ($amount && $amount > 0) {

                        if ($id === FeeTypeEnum::STUDYFEE->value) {

                            if ($student->is_zindany_syase == 1) {
                                $discountId = null;
                                $zindanySyaseDiscountPercentage = Setting::where('key', 'zindany_syase_discount_percentage')->where('school_id', $schoolId)->value('value');
                                $shahidanaDiscountPercentage = null;
                                $governmentDiscountPercentage = null;
                            } else if ($student->is_shahidana == 1) {
                                $discountId = null;
                                $zindanySyaseDiscountPercentage = null;
                                $shahidanaDiscountPercentage = Setting::where('key', 'shahidana_discount_percentage')->where('school_id', $schoolId)->value('value');
                                $governmentDiscountPercentage = null;
                            } else {
                                $discountId = Discount::where('academic_context_id', $academicContext->id)->value('id');
                                $zindanySyaseDiscountPercentage = null;
                                $shahidanaDiscountPercentage = null;
                                $governmentDiscountPercentage = Setting::where('key', 'government_discount_percentage')->where('school_id', $schoolId)->value('value');
                            }
                        } else {
                            $governmentDiscountPercentage = null;
                            $discountId = null;
                            $zindanySyaseDiscountPercentage = null;
                            $shahidanaDiscountPercentage = null;
                        }

                        StudentFeeTransaction::create([
                            'student_id' => $student->id,
                            'academic_context_id' => $academicContext->id,
                            'fee_type_id' => $id,
                            'discount_id' => $discountId,
                            'government_discount_percentage' => $governmentDiscountPercentage,
                            'zindany_syase_discount_percentage' => $zindanySyaseDiscountPercentage,
                            'shahidana_discount_percentage' => $shahidanaDiscountPercentage,
                            'date' => $now,
                            'note' => FeeTypeEnum::labelByValue($id),
                            'debt_amount' => $amount,
                            'credit_amount' => 0,
                            'added_by' => $userId,
                        ]);
                    }
                }
            } else {
                return ApiResponseService::error([], __('trans.academic_structure_not_setup'), 400);
            }

            DB::commit();

            return ApiResponseService::success([
                'student' => $student,
                'attachments' => $uploadedAttachments,
                'cerificate_attachment' => $uploadedCertificateAttachment,
            ], 'Student created successfully');
        } catch (Throwable $e) {
            DB::rollBack();
            return ApiResponseService::error([], 'Something went wrong: ' . $e->getMessage(), 400);
        }
    }

    private function getTuitionFee($student)
    {
        return DB::table('department_school_class_prices')
            ->where('department_id', $student->department_id)
            ->where('school_class_id', $student->current_school_class_id)
            ->value('price');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $yearFilters = $request->validate(['academic_year_id' => 'nullable|integer|exists:academic_years,id']);

        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFilters($user);
        $isStaffAdmin = false;
        if (!$isStudent) {
            $staff = Staff::where('user_id', $user->id)->first();
            $isStaffAdmin = $staff->type === StaffTypeEnum::ADMIN->value;
        }

        $student = Student::query()
            ->with([
                'user:id,name,email,phone_number,role_id,plain_password',
                // 'guardian:id,full_name,job,kinship',
                'schoolClass:id,name',
                'section:id,name',
                'school:id,name',
                'department:id,name',
                'addedBy:id,name',
                'status:id,name',
                'classSubjects' => function ($query) use ($schoolId, $yearFilters) {
                    AcademicYearScope::apply($query, $yearFilters['academic_year_id'] ?? null);
                    $query->whereHas('academicContext', function ($q) use ($schoolId) {
                        $q->where('school_id', $schoolId);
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
                'certificateAttachment',
            ])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        // Manually reveal the hidden attribute for the nested user relation
        if ($student->user && $isStaffAdmin) {
            $student->user->makeVisible('plain_password');
        }
        return ApiResponseService::success($student, 'Student retrieved successfully');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFilters($user);
        [$currentDepartmentId, $currentSchoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $student = Student::query()
            ->with(['user'])
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $user = $student->user;

        $feeService = app(AcademicYearTuitionService::class);
        $oldYearId = $student->department?->academic_year_id;
        $oldTuition = $oldYearId ? $feeService->findFeeForYear($student, $oldYearId, FeeTypeEnum::STUDYFEE->value) : null;
        $oldData = $student->toArray();
        $oldData['tuition_fee'] = $oldTuition?->debt_amount ?? $this->getTuitionFee($student);

        $validator = Validator::make($request->all(), StudentValidator::updateStudentRules($user, $student));

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        DB::beginTransaction();

        try {

            $userData = Arr::only($data, ['name', 'email', 'phone_number', 'role_id']);
            if (!empty($data['password'])) {
                $userData['password'] = Hash::make($data['password']);
                $userData['plain_password'] = $data['password'];
                //$userData['code'] = $data['student_code'];
            }

            $user->update($userData);

            // Capture whether it changed inside the transaction block
            $passwordWasChanged = $user->wasChanged('password');

            $attachments = $data['attachments'] ?? [];
            $existingFiles = $student?->attachments->pluck('file_path')->toArray();
            $certificateAttachment = $data['certificate_attachment'] ?? null;
            $existingCertificateFile = $student?->certificateAttachment?->file_path;

            $studentData = Arr::except($data, ['name', 'email', 'phone_number', 'role_id', 'password', 'attachments', 'certificate_attachment']);
            if (empty($studentData['full_name']['en'])) {
                $studentData['full_name']['en'] = $studentData['full_name']['ckb'];
            }
            if (empty($studentData['full_name']['ar'])) {
                $studentData['full_name']['ar'] = $studentData['full_name']['ckb'];
            }


            $previousStudent = clone $student; // makes a copy of current attributes

            $student->update($studentData);

            $uploadedAttachments = [];
            $uploadedCertificateAttachment = null;

            if (!empty($attachments)) {
                $uploadedAttachments = FileUploadHelper::uploadMultipleAttachments(
                    $attachments,
                    'students/attachments',
                    $request->user()->id,
                    'App\Models\Student',
                    $student->id,
                    $existingFiles
                );
            }

            if ($certificateAttachment) {
                $uploadedCertificateAttachment = FileUploadHelper::uploadAttachment(
                    $certificateAttachment,
                    'students/certificates',
                    $request->user()->id,
                    'App\Models\Student',
                    $student->id,
                    $existingCertificateFile
                );
            }

            $previousDepartment = Department::select('school_id', 'academic_year_id')
                ->find($previousStudent->department_id);

            $previousAcademicContext = AcademicContext::query()
                ->where('school_id', $previousDepartment->school_id)
                ->where('academic_year_id', $previousDepartment->academic_year_id)
                ->where('department_id', $previousStudent->department_id)
                ->where('school_class_id', $previousStudent->current_school_class_id)
                ->where('section_id', $previousStudent->current_section_id)
                ->first();

            $updatedStudent = $student->fresh(['user']);

            $newDepartment = Department::select('school_id', 'academic_year_id')
                ->find($updatedStudent->department_id);

            $newAcademicContext = AcademicContext::query()
                ->where('school_id', $newDepartment->school_id)
                ->where('academic_year_id', $newDepartment->academic_year_id)
                ->where('department_id', $updatedStudent->department_id)
                ->where('school_class_id', $updatedStudent->current_school_class_id)
                ->where('section_id', $updatedStudent->current_section_id)
                ->first();

            $userId = $request->user()->id;
            $now = now()->toDateTimeString();
            $currentSchoolId = $updatedStudent->school_id;
            $existingTuition = $feeService->findFeeForYear($updatedStudent, $newDepartment->academic_year_id, FeeTypeEnum::STUDYFEE->value);
            $tuitionFee = $existingTuition?->debt_amount ?? $this->getTuitionFee($updatedStudent);

            $placementChanged = false;
            foreach (['school_id', 'department_id', 'current_school_class_id', 'current_section_id'] as $field) {
                $placementChanged = $placementChanged || (int) $previousStudent->{$field} !== (int) $updatedStudent->{$field};
            }
            $tuitionChanged = $placementChanged
                || (bool) $previousStudent->is_zindany_syase !== (bool) $updatedStudent->is_zindany_syase
                || (bool) $previousStudent->is_shahidana !== (bool) $updatedStudent->is_shahidana;
            $feesChanged = $placementChanged;
            foreach (['is_zindany_syase', 'is_shahidana', 'has_first_semester_food', 'has_second_semester_food', 'has_book', 'has_clothing', 'has_student_identity'] as $field) {
                $feesChanged = $feesChanged || (bool) $previousStudent->{$field} !== (bool) $updatedStudent->{$field};
            }

            if ($feesChanged && (!$previousAcademicContext || !$newAcademicContext)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['academic_context' => [__('trans.academic_structure_not_setup')]]);
            }
            if ($feesChanged) {
                if (is_null($tuitionFee)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['tuition_fee' => [__('trans.departmnet_school_class_price_not_available')]]);
                }
                $feeTypes = [
                    FeeTypeEnum::STUDYFEE->value => $tuitionFee,
                    FeeTypeEnum::FIRSTSEMESTERFOOD->value => $data['has_first_semester_food'] ? Setting::where('key', 'first_semester_food_fee')->where('school_id', $currentSchoolId)->value('value') : null,
                    FeeTypeEnum::BOOK->value => $data['has_book'] ? Setting::where('key', 'book_fee')->where('school_id', $currentSchoolId)->value('value') : null,
                    FeeTypeEnum::CLOTHING->value => $data['has_clothing'] ? Setting::where('key', 'clothing_fee')->where('school_id', $currentSchoolId)->value('value') : null,
                    FeeTypeEnum::STUDENTIDENTITY->value => $data['has_student_identity'] ? Setting::where('key', 'student_identity_fee')->where('school_id', $currentSchoolId)->value('value') : null,
                    FeeTypeEnum::SECONDSEMESTERFOOD->value => $data['has_second_semester_food'] ? Setting::where('key', 'second_semester_food_fee')->where('school_id', $currentSchoolId)->value('value') : null,
                ];

                foreach ($feeTypes as $id => $amount) {

                    $existingTransaction = $feeService->findFeeForYear($updatedStudent, $newDepartment->academic_year_id, $id);

                    $academicContext = $previousAcademicContext->id === $newAcademicContext->id ? $previousAcademicContext : $newAcademicContext;

                    if ($id === FeeTypeEnum::STUDYFEE->value) {
                        if ($existingTransaction && !$tuitionChanged) {
                            continue;
                        }
                        if ($existingTransaction && !$placementChanged) {
                            $academicContext = $existingTransaction->academicContext;
                        } else {
                            $academicContext = AcademicContext::firstOrCreate([
                                'school_id' => $updatedStudent->school_id,
                                'academic_year_id' => $newDepartment->academic_year_id,
                                'department_id' => $updatedStudent->department_id,
                                'school_class_id' => $updatedStudent->current_school_class_id,
                                'section_id' => null, 'semester_id' => null, 'subject_id' => null,
                            ]);
                        }

                        if ($updatedStudent->is_zindany_syase == 1) {
                            $discountId = null;
                            $zindanySyaseDiscountPercentage = Setting::where('key', 'zindany_syase_discount_percentage')->where('school_id', $currentSchoolId)->value('value');
                            $shahidanaDiscountPercentage = null;
                            $governmentDiscountPercentage = null;
                        } else if ($updatedStudent->is_shahidana == 1) {
                            $discountId = null;
                            $zindanySyaseDiscountPercentage = null;
                            $shahidanaDiscountPercentage = Setting::where('key', 'shahidana_discount_percentage')->where('school_id', $currentSchoolId)->value('value');
                            $governmentDiscountPercentage = null;
                        } else {
                            $discountId = Discount::where('academic_context_id', $academicContext->id)->value('id');
                            $zindanySyaseDiscountPercentage = null;
                            $shahidanaDiscountPercentage = null;
                            $governmentDiscountPercentage = Setting::where('key', 'government_discount_percentage')->where('school_id', $currentSchoolId)->value('value');
                        }
                        if ($existingTransaction) {
                            // update existing transaction (old one)
                            $existingTransaction->update([
                                'academic_context_id' => $academicContext->id, // migrate if changed
                                'discount_id' => $discountId,
                                'government_discount_percentage' => $governmentDiscountPercentage,
                                'zindany_syase_discount_percentage' => $zindanySyaseDiscountPercentage,
                                'shahidana_discount_percentage' => $shahidanaDiscountPercentage,
                                'debt_amount' => $amount,
                            ]);
                        } else {
                            // create new if not found
                            StudentFeeTransaction::create([
                                'student_id' => $previousStudent->id,
                                'academic_context_id' => $academicContext->id,
                                'fee_type_id' => $id,
                                'discount_id' => $discountId,
                                'government_discount_percentage' => $governmentDiscountPercentage,
                                'zindany_syase_discount_percentage' => $zindanySyaseDiscountPercentage,
                                'shahidana_discount_percentage' => $shahidanaDiscountPercentage,
                                'date' => $now,
                                'note' => FeeTypeEnum::labelByValue($id),
                                'debt_amount' => $amount,
                                'credit_amount' => 0,
                                'added_by' => $userId,
                            ]);
                        }
                    } else {
                        $governmentDiscountPercentage = null;
                        $discountId = null;
                        $zindanySyaseDiscountPercentage = null;
                        $shahidanaDiscountPercentage = null;
                        // Other fees → respect toggles

                        if ($amount && $amount > 0) {
                            if ($existingTransaction) {
                                // 🔥 migrate to new academic context if changed
                                $existingTransaction->update([
                                    'academic_context_id' => $academicContext->id,
                                    'discount_id' => $discountId,
                                    'government_discount_percentage' => $governmentDiscountPercentage,
                                    'zindany_syase_discount_percentage' => $zindanySyaseDiscountPercentage,
                                    'shahidana_discount_percentage' => $shahidanaDiscountPercentage,
                                    'debt_amount' => $amount,
                                ]);
                            } else {
                                // create new
                                StudentFeeTransaction::create([
                                    'student_id' => $previousStudent->id,
                                    'academic_context_id' => $academicContext->id,
                                    'fee_type_id' => $id,
                                    'discount_id' => $discountId,
                                    'government_discount_percentage' => $governmentDiscountPercentage,
                                    'zindany_syase_discount_percentage' => $zindanySyaseDiscountPercentage,
                                    'shahidana_discount_percentage' => $shahidanaDiscountPercentage,
                                    'date' => $now,
                                    'note' => FeeTypeEnum::labelByValue($id),
                                    'debt_amount' => $amount,
                                    'credit_amount' => 0,
                                    'added_by' => $userId,
                                ]);
                            }
                        } else {
                            // If fee not selected anymore → delete it
                            if ($existingTransaction) {
                                $existingTransaction->delete();
                            }
                        }
                    }
                    // $existingTransaction = null;
                }
            }

            DB::commit();

            // ONLY delete the tokens out here after a successful DB commit!
            if ($passwordWasChanged) {
                $user->tokens()->delete();
            }

            $newData = $updatedStudent->toArray();
            $newData['tuition_fee'] = $tuitionFee;

            $this->actionLogService->log(
                oldData: $oldData,
                newData: $newData,
                action: 'update_student',
                studentId: $student->id,
                userId: $userId,
                note: 'Student updated from update method of student controller'
            );

            return ApiResponseService::success([
                'student' => $updatedStudent,
                'attachments' => $uploadedAttachments,
                'certificate_attachment' => $uploadedCertificateAttachment,
            ], 'Student updated successfully');
        } catch (Throwable $e) {
            DB::rollBack();
            return ApiResponseService::error([], 'Something went wrong: ' . $e->getMessage(), 400);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = $this->getStudentFilters($user);

        $student = Student::query()
            ->with('user')
            ->when($departmentId && $schoolId, function ($query) use ($isStudent, $departmentId, $schoolId) {
                if ($isStudent) {
                    $query->where('department_id', $departmentId)
                        ->where('school_id', $schoolId);
                } else {
                    $query->whereIn('department_id', $departmentId)
                        ->whereIn('school_id', $schoolId);
                }
            })
            ->findOrFail($id);

        $oldData = $student->toArray();

        $user = $student->user;

        $student->delete();

        if ($user) {
            $user->delete();
        }

        $this->actionLogService->log(
            oldData: $oldData,
            newData: [],
            action: 'delete_student',
            studentId: $student->id,
            userId: $user->id,
            note: 'Student deleted from destroy method of student controller'
        );

        return ApiResponseService::success(null, 'Student deleted successfully');
    }

    public function updateStatus(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'students' => 'required|array',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.status_id' => 'required|exists:statuses,id',
            'students.*.has_expected_payment_percentage' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $studentIds = collect($data['students'])->pluck('student_id');
        $students = Student::query()
            ->select('id', 'status_id', 'has_expected_payment_percentage')
            ->whereIn('id', $studentIds)
            ->get()
            ->keyBy('id');

        foreach ($data['students'] as $student) {

            $currentStudentId = $student['student_id'];
            $oldStudentModel = $students->get($currentStudentId);

            if (!$oldStudentModel) continue;

            $oldData = [
                'student_id' => $oldStudentModel->id,
                'status_id' => $oldStudentModel->status_id,
                'has_expected_payment_percentage' => $oldStudentModel->has_expected_payment_percentage,
            ];

            $newData = [
                'student_id' => $currentStudentId,
                'status_id' => $student['status_id'],
                'has_expected_payment_percentage' => $student['has_expected_payment_percentage'] ?? 1,
            ];

            $this->actionLogService->log(
                oldData: $oldData,
                newData: $newData,
                action: 'update_student_status',
                studentId: $currentStudentId,
                userId: $user->id,
                note: 'Student status updated from update status method of student controller'
            );

            Student::query()
                ->where('id', $student['student_id'])
                ->update([
                    'status_id' => $student['status_id'],
                    'has_expected_payment_percentage' => $student['has_expected_payment_percentage'] ?? 1,
                ]);
        }



        return ApiResponseService::success([], 'Student statuses updated successfully');
    }


    public function assignClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'students' => 'required|array|min:1',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.school_class_id' => 'required|exists:school_classes,id',
            'students.*.section_id' => 'required|exists:sections,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $filters = [
            //'semester_id' => $data['semester_id'],
        ];

        $this->studentService->assignStudentsToClasses(
            $data['students'],
            $filters,
            $request->user()->id
        );

        return ApiResponseService::success([], 'Students assigned to class successfully.');
    }

    public function assignSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'required|exists:semesters,id',
            'students' => 'required|array|min:1',
            'students.*.student_id' => 'required|exists:students,id',
            'students.*.subject_ids' => 'required|array|min:1',
            'students.*.subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $filters = [
            'semester_id' => $data['semester_id'],
        ];

        $this->studentService->assignStudentsToSubjects(
            $data['students'],
            $filters,
            $request->user()->id
        );

        return ApiResponseService::success([], 'Students assigned to subjects successfully.');
    }


    public function assignToClass(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'school_class_id' => 'required|exists:school_classes,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $this->studentService->assignStudentsToClasses(
            $data['student_ids'],
            $data['school_class_id'],
            $request->user()->id
        );

        return ApiResponseService::success([], 'Students assigned to class successfully.');
    }

    public function assignToSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'subject_ids' => 'required|array|min:1',
            'subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $this->studentService->assignStudentsToSubjects(
            $data['student_ids'],
            $data['subject_ids'],
            $request->user()->id
        );

        return ApiResponseService::success([], 'Subjects assigned to students successfully.');
    }

    public function removeClasses(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'school_class_ids' => 'required|array|min:1',
            'school_class_ids.*' => 'exists:school_classes,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $this->studentService->removeClassesFromStudents(
            $data['student_ids'],
            $data['school_class_ids']
        );

        return ApiResponseService::success([], 'Classes removed from students successfully.');
    }

    public function removeSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'subject_ids' => 'required|array|min:1',
            'subject_ids.*' => 'exists:subjects,id',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        $this->studentService->removeSubjectsFromStudents(
            $data['student_ids'],
            $data['subject_ids']
        );

        return ApiResponseService::success([], 'Subjects removed from students successfully.');
    }

    public function exportStudents(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($user);

        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:students,id',
        ]);

        $students = Student::query()
            ->with('department:id,name', 'schoolClass:id,name', 'section:id,name')
            ->select(
                'id',
                'user_id',
                'full_name',
                'student_code',
                'department_id',
                'current_school_class_id',
                'current_section_id'
            )
            ->with('user:id,email,plain_password')
            ->whereIn('id', $validated['ids'])
            ->where('school_id', $schoolId)
            ->get();

        // Generate readable timestamped filename
        $timestamp = Carbon::now()->format('Y-m-d_his');
        $fileName = "students_export_{$timestamp}.xlsx";

        return Excel::download(new StudentsExport($students), $fileName);
    }

    public function duplicateSemesterSubjects(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'old_semester_id' => 'required|exists:semesters,id',
            'new_semester_id' => 'required|exists:semesters,id',
            'department_id' => 'nullable|exists:departments,id',
            'only_failed_subjects' => 'nullable|boolean',
            'passing_mark' => 'nullable|numeric',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $data = $validator->validated();

        try {
            DB::beginTransaction();
            $this->studentService->duplicateSemesterSubjects(
                $data['old_semester_id'],
                $data['new_semester_id'],
                $request->user()->id,
                $data['department_id'] ?? null,
                $data['only_failed_subjects'] ?? false,
                $data['passing_mark'] ?? 50.0
            );
            DB::commit();

            return ApiResponseService::success([], 'Semester subjects and staff duplicated successfully.');
        } catch (Throwable $e) {
            DB::rollBack();
            return ApiResponseService::error([], 'Something went wrong: ' . $e->getMessage(), 400);
        }
    }

    private function getStudentFilters(User $user): array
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
