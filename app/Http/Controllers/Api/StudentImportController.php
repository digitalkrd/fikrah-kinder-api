<?php

namespace App\Http\Controllers\Api;

use Exception;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Role;
use App\Enums\RoleTypeEnum;
use App\Models\Shift;
use App\Models\School;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Discount;
use App\Enums\FeeTypeEnum;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Helpers\UtilityHelper;
use App\Models\AcademicContext;
use App\Services\StudentService;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\ApiResponseService;
use Illuminate\Support\Facades\Hash;
use App\Models\StudentFeeTransaction;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class StudentImportController extends Controller
{
    public function __construct(protected StudentService $studentService) {}

    public function store(Request $request)
    {
        // Validate the uploaded file
        $validator = Validator::make($request->all(), [
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240', // Max 10MB
        ]);

        if ($validator->fails()) {
            return ApiResponseService::validation($validator->errors(), __('trans.validation_failed'));
        }

        $file = $request->file('excel_file');
        $authUser = $request->user();
        [$departmentId, $schoolId] = UtilityHelper::getDepartmentAndSchoolId($authUser);

        try {
            // Load the Excel file
            $spreadsheet = IOFactory::load($file->getPathname());
            $worksheet = $spreadsheet->getActiveSheet();
            $data = $worksheet->toArray();

            // Remove header row
            $headers = array_shift($data);

            // Map headers to column indices for easy access
            $headerMap = array_flip(array_map('trim', array_map('strtolower', $headers)));

            // Filter out empty rows
            $data = array_filter($data, function ($row) {
                return !empty(array_filter($row));
            });

            $totalRows = count($data);
            $processedCount = 0;
            $errorCount = 0;
            $errors = [];
            $successfulStudents = [];
            $credentials = [];

            // Process in batches to avoid memory issues
            $batchSize = 50; // Process 50 students at a time
            $batches = array_chunk($data, $batchSize);

            DB::beginTransaction();

            foreach ($batches as $batchIndex => $batch) {


                try {
                    foreach ($batch as $rowIndex => $row) {
                        $actualRowIndex = ($batchIndex * $batchSize) + $rowIndex + 2; // +2 because we removed header and Excel is 1-indexed

                        try {
                            // Extract data from Excel row
                            $studentData = $this->extractStudentDataFromRow($row, $headerMap, $schoolId, $authUser->id);

                            // Skip if required fields are missing
                            if (empty($studentData['name']) || empty($studentData['student_data']['full_name']['ckb'])) {
                                $errors[] = "Row {$actualRowIndex}: Missing required fields (name or full_name_ckb)";
                                $errorCount++;
                                continue;
                            }

                            // Never trust school/department/role values from the file
                            $this->assertRowIsAllowed($studentData, $authUser);

                            // Create the student
                            $student = $this->createStudentFromData($studentData, $request);

                            if ($student) {
                                $successfulStudents[] = $student;
                                // Generated passwords are not stored readable: return them once here
                                $credentials[] = [
                                    'student_code' => $studentData['code'],
                                    'name' => $studentData['name'],
                                    'password' => $studentData['password'],
                                ];
                                $processedCount++;
                            }
                        } catch (Exception $e) {
                            $errors[] = "Row {$actualRowIndex}: " . $e->getMessage();
                            $errorCount++;
                            // continue;

                            DB::rollBack();

                            return ApiResponseService::error([
                                'total_rows' => $totalRows,
                                'processed_successfully' => 0,
                                'failed_rows' => $errorCount,
                                'errors' => $errors,
                            ], "Import failed. No students were created.");
                        }
                    }

                    DB::commit();
                } catch (Exception $e) {

                    // Log exact details before rollback
                    Log::error("Student import failed", [
                        'row_index' => $actualRowIndex,
                        'error_message' => $e->getMessage(),
                        'student_data' => $studentData ?? null, // logs values extracted from Excel
                        'trace' => $e->getTraceAsString(),
                    ]);

                    DB::rollBack();
                    $errors[] = "Batch {$batchIndex} failed: " . $e->getMessage();
                    $errorCount += count($batch);

                    return ApiResponseService::error([
                        'total_rows' => $totalRows,
                        'processed_successfully' => 0,
                        'failed_rows' => $errorCount,
                        'errors' => $errors,
                    ], "Import failed. No students were created.");
                }
            }

            DB::commit();
            return ApiResponseService::success([
                'total_rows' => $totalRows,
                'processed_successfully' => $processedCount,
                'failed_rows' => $errorCount,
                'errors' => $errors,
                'students' => $successfulStudents,
                'credentials' => $credentials,
            ], "Import completed. {$processedCount} students created successfully, {$errorCount} failed.");
        } catch (Exception $e) {
            DB::rollBack();
            return ApiResponseService::error([], 'Failed to process Excel file: ' . $e->getMessage(), 400);
        }
    }

    private function extractStudentDataFromRow($row, $headerMap, $schoolId, $addedBy)
    {
        // Helper function to get value from row by column name
        $getValue = function ($columnName, $default = null) use ($row, $headerMap) {
            $index = $headerMap[strtolower($columnName)] ?? null;
            if ($index !== null && isset($row[$index])) {
                $value = trim($row[$index]);
                return empty($value) ? $default : $value;
            }
            return $default;
        };

        // Generate school code
        $schoolName = School::where('id', $schoolId)->value('name');
        $words = explode(' ', $schoolName);
        $abbreviation = strtoupper(collect($words)->map(fn($word) => $word[0])->join(''));
        $randomNumber = random_int(100000, 999999);
        $studentCode = $abbreviation . $randomNumber;

        // Handle phone number logic
        $phoneNumber = $getValue('phone_number');
        if (empty($phoneNumber)) {
            $phoneNumber = $getValue('parent_phone_number', '0');
        }

        // Handle birth date formatting
        $birthDate = $getValue('birth_date');
        if (!empty($birthDate)) {
            try {
                // Try to parse different date formats
                if (is_numeric($birthDate)) {
                    // Excel date serial number
                    $birthDate = Date::excelToDateTimeObject($birthDate)->format('Y-m-d');
                } else {
                    // String date
                    $birthDate = Carbon::parse($birthDate)->format('Y-m-d');
                }
            } catch (Exception $e) {
                throw new Exception("Invalid birth_date format");
            }
        }

        return [
            // User data
            'name' => $getValue('name'),
            'email' => $getValue('email'), // Can be null
            'phone_number' => $phoneNumber,
            'role_id' => $getValue('role_id', 4), // Default student role ID, adjust as needed
            'password' => str_pad(random_int(0, 99999999), 8, '0', STR_PAD_LEFT), // 8-digit random password
            'code' => $studentCode,

            // Student data
            'student_data' => [
                'full_name' => [
                    'en' => $getValue('full_name_en'), // Use CKB as fallback for EN
                    'ar' => $getValue('full_name_ckb'), // Use CKB as fallback for AR
                    'ckb' => $getValue('full_name_ckb')
                ],
                'record_page_number' => $getValue('record_page_number'),
                'school_id' => $getValue('school_id', $schoolId),
                'department_id' => $getValue('department_id'),
                'current_school_class_id' => $getValue('current_school_class_id'),
                'current_section_id' => $getValue('current_section_id'),
                'birth_date' => $birthDate,
                'religion_id' => $getValue('relegion_id'), // Note: typo in your column name
                'gender' => $getValue('gender', 'male'),
                'blood_group' => $getValue('blood_group'),
                'admission_date' => now()->format('Y-m-d'), // Current date as requested
                'birth_place' => $getValue('birth_place'),
                'nationality' => $getValue('nationality'),
                'address' => $getValue('address'),
                'status_id' => $getValue('status_id', 1), // Default status ID, adjust as needed
                'national_card_number' => $getValue('national_card_number'),
                'parwarda_student_code' => $getValue('parwarda_stuent_code'), // Note: typo in your column name
                'mother_full_name' => $getValue('mother_full_name'),
                'student_code' => $studentCode,
                'added_by' => $addedBy,
            ]
        ];
    }

    /**
     * Rejects a row that targets a school/department the importer does not belong to,
     * or that would give the new user a non-student (e.g. admin) role.
     */
    private function assertRowIsAllowed(array $studentData, User $authUser): void
    {
        $schoolId = (int) ($studentData['student_data']['school_id'] ?? 0);
        $departmentId = (int) ($studentData['student_data']['department_id'] ?? 0);

        if (! in_array($schoolId, UtilityHelper::getUserSchoolIds($authUser), true)) {
            throw new Exception('You are not allowed to import students into this school.');
        }

        $department = Department::query()->select('id', 'school_id')->find($departmentId);
        if (! $department || (int) $department->school_id !== $schoolId) {
            throw new Exception('The department does not belong to the selected school.');
        }

        [, $userDepartmentIds] = UtilityHelper::getSchoolAndDepartmentFilter($authUser);
        $userDepartmentIds = array_map('intval', (array) $userDepartmentIds);
        if (! empty($userDepartmentIds) && ! in_array($departmentId, $userDepartmentIds, true)) {
            throw new Exception('You are not allowed to import students into this department.');
        }

        $role = Role::query()->select('id', 'type', 'school_id')->find($studentData['role_id'] ?? null);
        if (! $role || $role->type !== RoleTypeEnum::STUDENT->value
            || ($role->school_id !== null && (int) $role->school_id !== $schoolId)) {
            throw new Exception('The role must be a student role of the selected school.');
        }
    }

    private function createStudentFromData($studentData, $request)
    {
        DB::beginTransaction();

        try {
            // 1. Create user
            $user = User::create([
                'name' => $studentData['name'],
                'email' => $studentData['email'],
                'phone_number' => $studentData['phone_number'],
                'role_id' => $studentData['role_id'],
                'password' => Hash::make($studentData['password']),
                'code' => $studentData['code'],
            ]);

            // Prepare student data
            $data = $studentData['student_data'];
            $data['user_id'] = $user->id;

            // Set default shift if empty
            // if (empty($data['shift_id'])) {
            $data['shift_id'] = Shift::where('school_id', $data['school_id'])->value('id');
            // }

            if (empty($data['address'])) {
                $data['address'] = '-';
            }

            // 2. Create student
            $student = Student::create($data);

            // 3. Assign to class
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

            // 4. Auto-create student fee transactions (same logic as original)
            $department = Department::select('school_id', 'academic_year_id')->find($student->department_id);


// 4.a Ensure department exists
            if (! $department) {
                Log::warning("Invalid department for student", [
                    'student_id' => $student->id,
                    'department_id' => $student->department_id,
                ]);
                return $student; // continue import, skip fee creation
            }

// 4.b Ensure department has school/year
            if (empty($department->school_id) || empty($department->academic_year_id)) {
                Log::warning("Department missing school_id or academic_year_id", [
                    'student_id' => $student->id,
                    'department_id' => $student->department_id,
                    'school_id' => $department->school_id,
                    'academic_year_id' => $department->academic_year_id,
                ]);
                return $student; // skip fee creation but continue import
            }

            $academicContext = AcademicContext::query()
                ->where('school_id', $department->school_id)
                ->where('academic_year_id', $department->academic_year_id)
                ->where('department_id', $student->department_id)
                ->where('school_class_id', $student->current_school_class_id)
                ->where('section_id', $student->current_section_id)
                ->first();


// 4.d If no academic context found, log instead of throw
            if (! $academicContext) {
                Log::warning("Missing academic context for student", [
                    'student_id' => $student->id,
                    'department_id' => $student->department_id,
                    'school_class_id' => $student->current_school_class_id,
                    'section_id' => $student->current_section_id,
                    'school_id' => $department->school_id,
                    'academic_year_id' => $department->academic_year_id,
                ]);
                return $student; // skip fee creation, continue import
            }

            if ($academicContext) {
                $userId = $request->user()->id;
                $now = now()->toDateTimeString();
                $tuitionFee = $this->getTuitionFee($student);

                if (!is_null($tuitionFee)) {
                    $feeTypes = [
                        FeeTypeEnum::STUDYFEE->value => $tuitionFee,
                    ];

                    foreach ($feeTypes as $id => $amount) {
                        if ($amount && $amount > 0) {
                            $discountId = null;
                            $zindanySyaseDiscountPercentage = null;
                            $shahidanaDiscountPercentage = null;
                            $governmentDiscountPercentage = null;

                            if ($id === FeeTypeEnum::STUDYFEE->value) {
                                if ($student->is_zindany_syase == 1) {
                                    $zindanySyaseDiscountPercentage = Setting::where('key', 'zindany_syase_discount_percentage')
                                        ->where('school_id', $data['school_id'])->value('value');
                                } else if ($student->is_shahidana == 1) {
                                    $shahidanaDiscountPercentage = Setting::where('key', 'shahidana_discount_percentage')
                                        ->where('school_id', $data['school_id'])->value('value');
                                } else {
                                    $discountId = Discount::where('academic_context_id', $academicContext->id)->value('id');
                                    $governmentDiscountPercentage = Setting::where('key', 'government_discount_percentage')
                                        ->where('school_id', $data['school_id'])->value('value');
                                }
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
                }
            }

            DB::commit();
            return $student;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function getTuitionFee($student)
    {
        return DB::table('department_school_class_prices')
            ->where('department_id', $student->department_id)
            ->where('school_class_id', $student->current_school_class_id)
            ->value('price');
    }
}
