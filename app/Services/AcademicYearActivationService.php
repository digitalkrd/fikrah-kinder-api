<?php

namespace App\Services;

use App\Enums\StatusEnum;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\Setting;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

class AcademicYearActivationService
{
    /** Caller holds the school/year locks and transaction. */
    public function activate(AcademicYear $year): void
    {
        if ((int) $year->status_id === StatusEnum::ACTIVE->value) {
            return;
        }
        AcademicYear::where('school_id', $year->school_id)->where('id', '!=', $year->id)
            ->where('status_id', '!=', StatusEnum::INACTIVE->value)
            ->update(['status_id' => StatusEnum::INACTIVE->value]);
        Department::where('school_id', $year->school_id)->update(['academic_year_id' => $year->id]);
        $balance = Setting::where('key', 'leave_request_balance')->where('school_id', $year->school_id)->value('value') ?? 0;
        Staff::query()->excludeSuperAdmin()
            ->whereHas('schools', fn ($query) => $query->where('schools.id', $year->school_id))
            ->update(['leave_request_balance' => $balance,
                'remaining_leave_request_balance' => DB::raw('remaining_leave_request_balance + '.(float) $balance)]);
        $year->status_id = StatusEnum::ACTIVE->value;
        $year->save();
    }
}
