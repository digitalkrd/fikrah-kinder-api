<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AcademicYearScope;

use App\Enums\FeeTypeEnum;
use App\Enums\StatusEnum;
use App\Helpers\UtilityHelper;
use App\Http\Controllers\Controller;
use App\Models\AcademicContext;
use App\Models\Department;
use App\Models\Discount;
use App\Models\FeeType;
use App\Models\Student;
use App\Models\StudentFeeTransaction;
use App\Services\ApiResponseService;
use App\Services\StudentService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class StudentFeeTransactionImportController extends Controller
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
            $successfulTransactions = [];

            // Process in batches to avoid memory issues
            $batchSize = 50; // Process 50 transactions at a time
            $batches = array_chunk($data, $batchSize);

            DB::beginTransaction();

            foreach ($batches as $batchIndex => $batch) {


                try {
                    foreach ($batch as $rowIndex => $row) {
                        $actualRowIndex = ($batchIndex * $batchSize) + $rowIndex + 2; // +2 because we removed header and Excel is 1-indexed

                        try {
                            // Extract data from Excel row
                            $transactionData = $this->extractTransactionDataFromRow($row, $headerMap, $schoolId, $authUser->id, UtilityHelper::getUserSchoolIds($authUser));

                            // Skip if required fields are missing
                            if (empty($transactionData['student_id']) || empty($transactionData['fee_type_id']) || empty($transactionData['transaction_type'])) {
                                $errors[] = "Row {$actualRowIndex}: Missing required fields (student code or fee type or transaction_type)";
                                $errorCount++;
                                continue;
                            }
                            // Create the transaction
                            $transaction = $this->createTransactionFromData($transactionData, $request);

                            if (!empty($transaction)) {
                                $successfulTransactions[] = $transaction;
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
                            ], "Import failed. No transactions were created.", 400);
                        }
                    }

                    DB::commit();
                } catch (Exception $e) {

                    // Log exact details before rollback
                    Log::error("Transaction import failed", [
                        'row_index' => $actualRowIndex,
                        'error_message' => $e->getMessage(),
                        'transaction_data' => $transactionData ?? null, // logs values extracted from Excel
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
                    ], "Import failed. No transactions were created.");
                }
            }

            DB::commit();
            return ApiResponseService::success([
                'total_rows' => $totalRows,
                'processed_successfully' => $processedCount,
                'failed_rows' => $errorCount,
                'errors' => $errors,
                'transactions' => $successfulTransactions
            ], "Import completed. {$processedCount} transactions created successfully, {$errorCount} failed.");
        } catch (Exception $e) {
            DB::rollBack();
            return ApiResponseService::error([], 'Failed to process Excel file: ' . $e->getMessage(), 400);
        }
    }

    private function extractTransactionDataFromRow($row, $headerMap, $schoolId, $addedBy, array $allowedSchoolIds = [])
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

        $studentCode = $getValue('student_code');
        $feeType = $getValue('fee_type');
        $transactionType = $getValue('transaction_type');
        $debtAmount = 0;
        $creditAmount = 0;

        if ($transactionType === 'credit') {
            $creditAmount = $getValue('amount', 0);
        } else if ($transactionType === 'debt') {
            $debtAmount = $getValue('amount', 0);
        } else {
            throw new Exception("transaction type should be credit or debt");
        }

        // Handle transaction date formatting
        $transactionDate = $getValue('transaction_date');
        if (!empty($transactionDate)) {
            try {
                // Try to parse different date formats
                if (is_numeric($transactionDate)) {
                    // Excel date serial number
                    $transactionDate = Date::excelToDateTimeObject($transactionDate)->format('Y-m-d H:i:s');
                } else {
                    // String date
                    $transactionDate = Carbon::parse($transactionDate)->format('Y-m-d H:i:s');
                }
            } catch (Exception $e) {
                throw new Exception("Invalid transaction_date format");
            }
        }

        $student = Student::query()
            ->where('status_id', StatusEnum::ACTIVE->value)
            ->where('student_code', $studentCode)
            // Only students of the importer's own schools
            ->whereIn('school_id', $allowedSchoolIds)
            ->first();

        if (!$student) {
            throw new Exception("There isn`t an active student with student code $studentCode");
        }

        $feeType = FeeType::query()
            ->where('name', $feeType)
            ->where(fn($q) => $q->where('school_id', $student->school_id)->orWhereNull('school_id'))
            ->first();

        if (!$feeType) {
            throw new Exception("There isn`t fee type named $feeType");
        }

        $department = Department::select('school_id', 'academic_year_id')->find($student->department_id);

        $academicContext = AcademicContext::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year_id', $department->academic_year_id)
            ->where('department_id', $student->department_id)
            ->where('school_class_id', $student->current_school_class_id)
            ->where('section_id', $student->current_section_id)
            ->first();

        if (!$academicContext) {
            throw new Exception(__('trans.academic_structure_not_setup'));
        }

        return [
            'student' => $student,
            'transaction_type' => $transactionType,
            'student_id' => $student->id,
            'fee_type_id' => $feeType->id,
            'personal_discount_amount' => $getValue('personal_discount_amount'),
            'date' => $transactionDate ?? now()->format('Y-m-d H:i:s'),
            'debt_amount' => $debtAmount,
            'credit_amount' => $creditAmount,
            'note' => $getValue('note', FeeTypeEnum::labelByValue($feeType->id)),
            'academic_context_id'=> $academicContext->id,
            'added_by' => $addedBy,
        ];
    }

    private function createTransactionFromData($data, $request)
    {
        DB::beginTransaction();

        try {
            //fetch all discounts for this school + academic year + department + (student/class specific)
        $user = $request->user();
        [$isStudent, $departmentId, $schoolId] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $discounts = collect();
        $student = $data['student'];
        $academicContextId = $data['academic_context_id'];

        if ($data['fee_type_id'] == FeeTypeEnum::STUDYFEE->value) {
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
        $data = Arr::except($data, ['student', 'transaction_type']);
        foreach ($discounts as $discount) {
            // Skip if already applied for this student + context + discount
            $exists = StudentFeeTransaction::where('student_id', $student->id)
                ->where('academic_context_id', $academicContextId)
                ->where('discount_id', $discount->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $transactionData = $data;
            $transactionData['discount_id'] = $discount->id;

            if (!$applied) {
                // first discount gets actual amounts
                $applied = true;
            } else {
                //all others zeroed out
                $transactionData['debt_amount'] = 0;
                $transactionData['credit_amount'] = 0;
                $transactionData['personal_discount_amount'] = 0;
            }

            $transactions[] = StudentFeeTransaction::create($transactionData);
        }

        if (empty($transactions)) {
            $transactions[] = StudentFeeTransaction::create($data);
        }

            DB::commit();
            return $transactions;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
