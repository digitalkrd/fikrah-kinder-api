<?php

namespace App\Http\Controllers\Api;

use App\Enums\FeeTypeEnum;
use App\Enums\RoleTypeEnum;
use App\Http\Controllers\Controller;
use App\Models\AcademicContext;
use App\Models\Department;
use App\Models\Discount;
use App\Models\School;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentFeeTransaction;
use App\Models\User;
use App\Rules\RoleTypeRule;
use App\Services\ApiResponseService;
use App\Services\StudentService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class StudentImportController extends Controller
{
    public function __construct(protected StudentService $studentService) {}

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'role_id' => ['required', 'exists:roles,id', new RoleTypeRule([RoleTypeEnum::STUDENT->value])],
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'required|exists:departments,id',
            'current_school_class_id' => 'required|exists:school_classes,id',
            'current_section_id' => 'required|exists:sections,id',
            'status_id' => 'required|exists:statuses,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'admission_date' => 'nullable|date',
            'student_type' => 'nullable|in:zindany_syase,shahidana',
            'has_clothing' => 'nullable|boolean',
            'has_student_identity' => 'nullable|boolean',
            'has_first_semester_food' => 'nullable|boolean',
            'has_second_semester_food' => 'nullable|boolean',
            'has_book' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $sharedData = $validator->validated();
        $authUser = $request->user();
        $transactionStarted = false;

        try {
            $spreadsheet = IOFactory::load($request->file('excel_file')->getPathname());
            $rows = $spreadsheet->getActiveSheet()->toArray();
            $headers = array_shift($rows);

            if (empty($headers)) {
                return ApiResponseService::error([], 'The Excel file must include a header row.', 400);
            }

            $headerMap = array_flip(array_map(fn($header) => trim(strtolower((string) $header)), $headers));
            $rows = array_values(array_filter($rows, fn($row) => !empty(array_filter($row))));

            $totalRows = count($rows);
            $processedCount = 0;
            $errors = [];
            $successfulStudents = [];

            DB::beginTransaction();
            $transactionStarted = true;

            foreach ($rows as $rowIndex => $row) {
                $actualRowIndex = $rowIndex + 2;

                try {
                    $studentData = $this->extractStudentDataFromRow(
                        $row,
                        $headerMap,
                        $sharedData,
                        $authUser->id
                    );

                    if (empty($studentData['name']) || empty($studentData['student_data']['full_name']['ckb'])) {
                        throw new Exception('Missing required fields: name and full_name_ckb are required.');
                    }

                    $student = $this->createStudentFromData($studentData, $authUser->id);
                    $successfulStudents[] = $student;
                    $processedCount++;
                } catch (Exception $e) {
                    $errors[] = "Row {$actualRowIndex}: " . $e->getMessage();
                }
            }

            if ($processedCount === 0) {
                DB::rollBack();
                $transactionStarted = false;

                return ApiResponseService::error([
                    'total_rows' => $totalRows,
                    'processed_successfully' => 0,
                    'failed_rows' => count($errors),
                    'errors' => $errors,
                ], 'Import failed. No students were created.', 422);
            }

            DB::commit();
            $transactionStarted = false;

            return ApiResponseService::success([
                'total_rows' => $totalRows,
                'processed_successfully' => $processedCount,
                'failed_rows' => count($errors),
                'errors' => $errors,
                'students' => $successfulStudents,
            ], "Import completed. {$processedCount} students created successfully, " . count($errors) . ' failed.');
        } catch (Exception $e) {
            if ($transactionStarted) {
                DB::rollBack();
            }

            Log::error('Student import failed', [
                'error_message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return ApiResponseService::error([], 'Failed to process Excel file: ' . $e->getMessage(), 400);
        }
    }

    private function extractStudentDataFromRow(array $row, array $headerMap, array $sharedData, int $addedBy): array
    {
        $getValue = function (string $columnName, mixed $default = null) use ($row, $headerMap) {
            $index = $headerMap[strtolower($columnName)] ?? null;
            if ($index !== null && array_key_exists($index, $row)) {
                $value = is_string($row[$index]) ? trim($row[$index]) : $row[$index];
                return $value === '' || $value === null ? $default : $value;
            }

            return $default;
        };

        $studentCode = $this->generateStudentCode((int) $sharedData['school_id']);
        $phoneNumber = $getValue('phone_number', $getValue('parent_phone_number'));

        return [
            'name' => $getValue('name'),
            'email' => $getValue('email'),
            'phone_number' => $phoneNumber,
            'role_id' => $sharedData['role_id'],
            'password' => $this->generatePassword(),
            'code' => $studentCode,
            'student_data' => [
                'full_name' => [
                    'en' => $getValue('full_name_en', $getValue('full_name_ckb')),
                    'ar' => $getValue('full_name_ar', $getValue('full_name_ckb')),
                    'ckb' => $getValue('full_name_ckb'),
                ],
                'record_page_number' => $getValue('record_page_number'),
                'school_id' => $sharedData['school_id'],
                'department_id' => $sharedData['department_id'],
                'current_school_class_id' => $sharedData['current_school_class_id'],
                'current_section_id' => $sharedData['current_section_id'],
                'shift_id' => $sharedData['shift_id'] ?? null,
                'birth_date' => $this->formatExcelDate($getValue('birth_date'), 'birth_date'),
                'religion_id' => $getValue('religion_id'),
                'gender' => $getValue('gender'),
                'blood_group' => $getValue('blood_group'),
                'admission_date' => $sharedData['admission_date'] ?? now()->format('Y-m-d'),
                'birth_place' => $getValue('birth_place'),
                'nationality' => $getValue('nationality'),
                'address' => $getValue('address', '-'),
                'status_id' => $sharedData['status_id'],
                'national_card_number' => $getValue('national_card_number'),
                'average_mark' => $getValue('average_mark'),
                'parwarda_student_code' => $getValue('parwarda_student_code'),
                'mother_full_name' => $getValue('mother_full_name'),
                'registered_school' => $getValue('registered_school'),
                'student_code' => $studentCode,
                'is_zindany_syase' => ($sharedData['student_type'] ?? null) === 'zindany_syase',
                'is_shahidana' => ($sharedData['student_type'] ?? null) === 'shahidana',
                'has_clothing' => (bool) ($sharedData['has_clothing'] ?? false),
                'has_student_identity' => (bool) ($sharedData['has_student_identity'] ?? false),
                'has_first_semester_food' => (bool) ($sharedData['has_first_semester_food'] ?? false),
                'has_second_semester_food' => (bool) ($sharedData['has_second_semester_food'] ?? false),
                'has_book' => (bool) ($sharedData['has_book'] ?? false),
                'added_by' => $addedBy,
            ],
        ];
    }

    private function createStudentFromData(array $studentData, int $addedBy): Student
    {
        $user = User::create([
            'name' => $studentData['name'],
            'email' => $studentData['email'],
            'phone_number' => $studentData['phone_number'],
            'role_id' => $studentData['role_id'],
            'password' => Hash::make($studentData['password']),
            'plain_password' => $studentData['password'],
            'code' => $studentData['code'],
        ]);

        $data = $studentData['student_data'];
        $data['user_id'] = $user->id;

        if (empty($data['shift_id'])) {
            $data['shift_id'] = Shift::where('school_id', $data['school_id'])->value('id');
        }

        $this->validateStudentData($data);

        $student = Student::create($data);

        $this->studentService->assignStudentsToClasses([
            [
                'student_id' => $student->id,
                'school_class_id' => $data['current_school_class_id'],
                'section_id' => $data['current_section_id'],
            ],
        ], [], $addedBy);

        $this->createStudentFeeTransactions($student, $data, $addedBy);

        return $student;
    }

    private function validateStudentData(array $data): void
    {
        $validator = Validator::make($data, [
            'full_name.ckb' => 'required|string|max:255',
            'school_id' => 'required|exists:schools,id',
            'department_id' => 'required|exists:departments,id',
            'current_school_class_id' => 'required|exists:school_classes,id',
            'current_section_id' => 'required|exists:sections,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'birth_date' => 'required|date|before:today',
            'religion_id' => 'nullable|exists:religions,id',
            'gender' => 'required|in:male,female,other',
            'blood_group' => 'nullable|string|max:5',
            'admission_date' => 'required|date',
            'address' => 'nullable|string|max:500',
            'status_id' => 'required|exists:statuses,id',
            'national_card_number' => 'nullable|string|max:100',
            'average_mark' => 'nullable|numeric|min:0|max:100',
            'parwarda_student_code' => 'nullable|string|max:100',
            'mother_full_name' => 'nullable|string|max:255',
            'registered_school' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            throw new Exception($validator->errors()->first());
        }
    }

    private function createStudentFeeTransactions(Student $student, array $data, int $addedBy): void
    {
        $department = Department::select('school_id', 'academic_year_id')->find($student->department_id);

        if (!$department || empty($department->school_id) || empty($department->academic_year_id)) {
            Log::warning('Department missing school_id or academic_year_id during student import', [
                'student_id' => $student->id,
                'department_id' => $student->department_id,
            ]);
            return;
        }

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $student->department_id)
            ->where('school_class_id', $student->current_school_class_id)
            ->where('section_id', $student->current_section_id)
            ->first();

        if (!$academicContext) {
            Log::warning('Missing academic context during student import', [
                'student_id' => $student->id,
                'department_id' => $student->department_id,
                'school_class_id' => $student->current_school_class_id,
                'section_id' => $student->current_section_id,
            ]);
            return;
        }

        $feeTypes = [
            FeeTypeEnum::STUDYFEE->value => $this->getTuitionFee($student),
            FeeTypeEnum::FIRSTSEMESTERFOOD->value => $data['has_first_semester_food'] ? Setting::where('key', 'first_semester_food_fee')->where('school_id', $data['school_id'])->value('value') : null,
            FeeTypeEnum::BOOK->value => $data['has_book'] ? Setting::where('key', 'book_fee')->where('school_id', $data['school_id'])->value('value') : null,
            FeeTypeEnum::CLOTHING->value => $data['has_clothing'] ? Setting::where('key', 'clothing_fee')->where('school_id', $data['school_id'])->value('value') : null,
            FeeTypeEnum::STUDENTIDENTITY->value => $data['has_student_identity'] ? Setting::where('key', 'student_identity_fee')->where('school_id', $data['school_id'])->value('value') : null,
            FeeTypeEnum::SECONDSEMESTERFOOD->value => $data['has_second_semester_food'] ? Setting::where('key', 'second_semester_food_fee')->where('school_id', $data['school_id'])->value('value') : null,
        ];

        foreach ($feeTypes as $feeTypeId => $amount) {
            if (!$amount || $amount <= 0) {
                continue;
            }

            $discountId = null;
            $zindanySyaseDiscountPercentage = null;
            $shahidanaDiscountPercentage = null;
            $governmentDiscountPercentage = null;

            if ($feeTypeId === FeeTypeEnum::STUDYFEE->value) {
                if ($student->is_zindany_syase == 1) {
                    $zindanySyaseDiscountPercentage = Setting::where('key', 'zindany_syase_discount_percentage')->where('school_id', $data['school_id'])->value('value');
                } elseif ($student->is_shahidana == 1) {
                    $shahidanaDiscountPercentage = Setting::where('key', 'shahidana_discount_percentage')->where('school_id', $data['school_id'])->value('value');
                } else {
                    $discountId = Discount::where('academic_context_id', $academicContext->id)->value('id');
                    $governmentDiscountPercentage = Setting::where('key', 'government_discount_percentage')->where('school_id', $data['school_id'])->value('value');
                }
            }

            StudentFeeTransaction::create([
                'student_id' => $student->id,
                'academic_context_id' => $academicContext->id,
                'fee_type_id' => $feeTypeId,
                'discount_id' => $discountId,
                'government_discount_percentage' => $governmentDiscountPercentage,
                'zindany_syase_discount_percentage' => $zindanySyaseDiscountPercentage,
                'shahidana_discount_percentage' => $shahidanaDiscountPercentage,
                'date' => now()->toDateTimeString(),
                'note' => FeeTypeEnum::labelByValue($feeTypeId),
                'debt_amount' => $amount,
                'credit_amount' => 0,
                'added_by' => $addedBy,
            ]);
        }
    }

    private function formatExcelDate(mixed $value, string $fieldName): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Date::excelToDateTimeObject($value)->format('Y-m-d');
            }

            return Carbon::parse($value)->format('Y-m-d');
        } catch (Exception) {
            throw new Exception("Invalid {$fieldName} format");
        }
    }

    private function generateStudentCode(int $schoolId): string
    {
        $schoolName = School::where('id', $schoolId)->value('name') ?: 'STUDENT';
        $words = preg_split('/\s+/', trim($schoolName));
        $abbreviation = strtoupper(collect($words)->filter()->map(fn($word) => $word[0])->join(''));

        return $abbreviation . random_int(100000, 999999);
    }

    private function generatePassword(): string
    {
        return str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function getTuitionFee(Student $student): mixed
    {
        return DB::table('department_school_class_prices')
            ->where('department_id', $student->department_id)
            ->where('school_class_id', $student->current_school_class_id)
            ->value('price');
    }
}
