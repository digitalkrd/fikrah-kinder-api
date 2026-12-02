<?php

namespace App\Http\Middleware;

use App\Helpers\UtilityHelper;
use App\Services\ApiResponseService;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests that reference records of a school the user does not belong to.
 *
 * Controllers take ids such as department_id, student_id or staff_id from the request and
 * only check that they exist. This guard checks every such id, at any depth of the input
 * (e.g. students.*.student_id), against the user's own schools before the controller runs.
 * It also stops anyone but the platform super admin from handing out the super_admin role.
 */
class TenantInputGuard
{
    /** Input field name => how its ids are tied to a school. */
    private const FIELDS = [
        'school_id' => ['schools', 'self'],
        'school_ids' => ['schools', 'self'],
        'department_id' => ['departments', 'school'],
        'department_ids' => ['departments', 'school'],
        'academic_year_id' => ['academic_years', 'school'],
        'semester_id' => ['semesters', 'school_or_department'],
        'semester_ids' => ['semesters', 'school_or_department'],
        'old_semester_id' => ['semesters', 'school_or_department'],
        'new_semester_id' => ['semesters', 'school_or_department'],
        'school_class_id' => ['school_classes', 'school_or_department'],
        'school_class_ids' => ['school_classes', 'school_or_department'],
        'current_school_class_id' => ['school_classes', 'school_or_department'],
        'section_id' => ['sections', 'school_or_department'],
        'section_ids' => ['sections', 'school_or_department'],
        'current_section_id' => ['sections', 'school_or_department'],
        'subject_id' => ['subjects', 'school_or_department'],
        'subject_ids' => ['subjects', 'school_or_department'],
        'student_id' => ['students', 'school'],
        'student_ids' => ['students', 'school'],
        'staff_id' => ['staffs', 'staff'],
        'staff_ids' => ['staffs', 'staff'],
        'role_id' => ['roles', 'school_or_global'],
        'fee_type_id' => ['fee_types', 'school_or_global'],
        'expense_type_id' => ['expense_types', 'school'],
        'shift_id' => ['shifts', 'school'],
        'academic_context_id' => ['academic_contexts', 'school'],
        'activity_id' => ['activities', 'context'],
        'activity_ids' => ['activities', 'context'],
        'discount_id' => ['discounts', 'context'],
        'homework_id' => ['homeworks', 'context'],
        'leave_request_id' => ['leave_requests', 'context'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || UtilityHelper::isSuperAdmin($user)) {
            return $next($request);
        }

        $ids = $this->collectIds($request->all());
        if ($ids === []) {
            return $next($request);
        }

        $schoolIds = UtilityHelper::getUserSchoolIds($user);

        foreach ($ids as $field => $values) {
            [$table, $mode] = self::FIELDS[$field];
            if (! $this->allBelong($table, $mode, $values, $schoolIds)) {
                return ApiResponseService::error(['field' => $field], 'Unauthorized', 403);
            }
        }

        if (isset($ids['role_id']) && DB::table('roles')->whereIn('id', $ids['role_id'])
            ->whereRaw('LOWER(TRIM(name)) = ?', [UtilityHelper::SUPER_ADMIN_ROLE])->exists()) {
            return ApiResponseService::error(['field' => 'role_id'], 'Unauthorized', 403);
        }

        return $next($request);
    }

    /** @return array<string, int[]> field name => distinct ids found anywhere in the input */
    private function collectIds(array $input): array
    {
        $ids = [];
        foreach (Arr::dot($input) as $key => $value) {
            $segments = array_values(array_filter(explode('.', (string) $key), fn ($s) => ! ctype_digit($s)));
            $field = end($segments);
            if (! is_string($field) || ! isset(self::FIELDS[$field])) {
                continue;
            }
            $id = is_int($value) ? $value : ((is_string($value) && ctype_digit(trim($value))) ? (int) trim($value) : 0);
            if ($id > 0) {
                $ids[$field][] = $id;
            }
        }

        return array_map(fn ($values) => array_values(array_unique($values)), $ids);
    }

    private function allBelong(string $table, string $mode, array $ids, array $schoolIds): bool
    {
        $query = DB::table($table)->whereIn("{$table}.id", $ids);

        match ($mode) {
            'self' => $query->whereIn("{$table}.id", $schoolIds),
            'school' => $query->whereIn("{$table}.school_id", $schoolIds),
            'school_or_global' => $query->where(fn (Builder $q) => $q
                ->whereIn("{$table}.school_id", $schoolIds)->orWhereNull("{$table}.school_id")),
            // Older rows may have no school_id; fall back to their department's school.
            'school_or_department' => $query->where(fn (Builder $q) => $q
                ->whereIn("{$table}.school_id", $schoolIds)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull("{$table}.school_id")
                    ->whereIn("{$table}.department_id", DB::table('departments')->select('id')->whereIn('school_id', $schoolIds)))),
            'staff' => $query->whereIn("{$table}.id", DB::table('school_staff')->select('staff_id')->whereIn('school_id', $schoolIds)),
            'context' => $query->whereIn("{$table}.academic_context_id", DB::table('academic_contexts')->select('id')->whereIn('school_id', $schoolIds)),
        };

        return $query->distinct()->count("{$table}.id") === count($ids);
    }
}
