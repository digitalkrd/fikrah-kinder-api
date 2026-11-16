<?php

namespace App\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Database guards also cover bulk writes and queued jobs, which bypass model events. */
class AcademicYearLocks
{
    public const MESSAGE = 'ACADEMIC_YEAR_LOCKED';

    public static function targets(): array
    {
        $targets = [];
        foreach (['activities', 'homeworks', 'attendances', 'staff_attendances',
            'student_assessments', 'student_feedbacks', 'timetables', 'student_class_subjects',
            'staff_class_subjects', 'discounts', 'student_fee_transactions',
            'profit_fee_transactions', 'expenses', 'leave_requests', 'notifications'] as $table) {
            $targets[$table] = '(SELECT academic_year_id FROM academic_contexts WHERE id = ROW.academic_context_id)';
        }
        $targets['academic_contexts'] = 'ROW.academic_year_id';
        $targets['student_activities'] = '(SELECT c.academic_year_id FROM activities a JOIN academic_contexts c ON c.id = a.academic_context_id WHERE a.id = ROW.activity_id)';
        $targets['assessment_details'] = '(SELECT c.academic_year_id FROM student_assessments a JOIN academic_contexts c ON c.id = a.academic_context_id WHERE a.id = ROW.student_assessment_id)';

        $attachments = [];
        foreach (['Homework' => 'homeworks', 'Activity' => 'activities', 'StudentAssessment' => 'student_assessments', 'StudentFeedback' => 'student_feedbacks', 'Notification' => 'notifications'] as $model => $table) {
            if (Schema::hasTable($table)) {
                $type = DB::getPdo()->quote('App\\Models\\'.$model);
                $attachments[] = "WHEN ROW.attachable_type = {$type} THEN (SELECT c.academic_year_id FROM {$table} p JOIN academic_contexts c ON c.id = p.academic_context_id WHERE p.id = ROW.attachable_id)";
            }
        }
        if ($attachments) {
            $targets['attachments'] = '(CASE '.implode(' ', $attachments).' ELSE NULL END)';
        }

        return $targets;
    }

    public static function install(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Academic year locks require PostgreSQL or SQLite.');
        }
        if ($driver === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE FUNCTION assert_academic_year_unlocked(year_id bigint) RETURNS void LANGUAGE plpgsql AS $$
DECLARE locked boolean;
BEGIN
    SELECT is_locked INTO locked FROM academic_years WHERE id = year_id FOR SHARE;
    IF locked THEN
        RAISE EXCEPTION 'ACADEMIC_YEAR_LOCKED';
    END IF;
END;
$$;
SQL);
        }
        foreach (self::targets() as $table => $expression) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            self::installTable($table, $expression, $driver);
        }
        self::installYearGuard($driver);
    }

    private static function paymentException(string $table): string
    {
        if ($table !== 'student_fee_transactions') {
            return '0 = 1';
        }

        // Only append a plain payment. Never edit a charge or introduce a discount.
        return 'COALESCE(NEW.debt_amount, -1) = 0 AND COALESCE(NEW.credit_amount, 0) > 0 AND NEW.discount_id IS NULL'
            .' AND COALESCE(NEW.personal_discount_amount, 0) = 0'
            .' AND COALESCE(NEW.government_discount_percentage, 0) = 0'
            .' AND COALESCE(NEW.zindany_syase_discount_percentage, 0) = 0'
            .' AND COALESCE(NEW.shahidana_discount_percentage, 0) = 0';
    }

    private static function installTable(string $table, string $expression, string $driver): void
    {
        $old = str_replace('ROW.', 'OLD.', $expression);
        $new = str_replace('ROW.', 'NEW.', $expression);
        $payment = self::paymentException($table);
        if ($driver === 'pgsql') {
            DB::unprepared(<<<SQL
CREATE FUNCTION guard_year_{$table}() RETURNS trigger LANGUAGE plpgsql AS \$\$
BEGIN
    IF TG_OP <> 'INSERT' THEN
        PERFORM assert_academic_year_unlocked({$old});
    END IF;
    IF TG_OP <> 'DELETE' THEN
        IF NOT (TG_OP = 'INSERT' AND ({$payment})) THEN
            PERFORM assert_academic_year_unlocked({$new});
        END IF;
        RETURN NEW;
    END IF;
    RETURN OLD;
END;
\$\$;
CREATE TRIGGER academic_year_lock BEFORE INSERT OR UPDATE OR DELETE ON {$table}
FOR EACH ROW EXECUTE FUNCTION guard_year_{$table}();
SQL);

            return;
        }
        foreach (['INSERT', 'UPDATE', 'DELETE'] as $operation) {
            $checks = [];
            if ($operation !== 'INSERT') {
                $checks[] = "EXISTS (SELECT 1 FROM academic_years WHERE id = {$old} AND is_locked = 1)";
            }
            if ($operation !== 'DELETE') {
                $check = "EXISTS (SELECT 1 FROM academic_years WHERE id = {$new} AND is_locked = 1)";
                $checks[] = $operation === 'INSERT' ? "({$check} AND NOT ({$payment}))" : $check;
            }
            $condition = implode(' OR ', $checks);
            DB::unprepared("CREATE TRIGGER year_lock_{$table}_{$operation} BEFORE {$operation} ON {$table} WHEN {$condition} BEGIN SELECT RAISE(ABORT, 'ACADEMIC_YEAR_LOCKED'); END");
        }
    }

    private static function installYearGuard(string $driver): void
    {
        // Lock/unlock is the only permitted change to locked year metadata.
        if ($driver === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE FUNCTION guard_locked_academic_year() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.is_locked THEN
        IF TG_OP = 'DELETE' THEN
            RAISE EXCEPTION 'ACADEMIC_YEAR_LOCKED';
        END IF;
        IF (to_jsonb(OLD) - 'is_locked' - 'updated_at') IS DISTINCT FROM (to_jsonb(NEW) - 'is_locked' - 'updated_at') THEN
            RAISE EXCEPTION 'ACADEMIC_YEAR_LOCKED';
        END IF;
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER academic_year_lock BEFORE UPDATE OR DELETE ON academic_years
FOR EACH ROW EXECUTE FUNCTION guard_locked_academic_year();
SQL);
        } else {
            $columns = array_diff(Schema::getColumnListing('academic_years'), ['is_locked', 'updated_at']);
            $changed = implode(' OR ', array_map(fn ($column) => "OLD.\"{$column}\" IS NOT NEW.\"{$column}\"", $columns));
            DB::unprepared("CREATE TRIGGER year_lock_metadata BEFORE UPDATE ON academic_years WHEN OLD.is_locked = 1 AND ({$changed}) BEGIN SELECT RAISE(ABORT, 'ACADEMIC_YEAR_LOCKED'); END");
            DB::unprepared("CREATE TRIGGER year_lock_delete BEFORE DELETE ON academic_years WHEN OLD.is_locked = 1 BEGIN SELECT RAISE(ABORT, 'ACADEMIC_YEAR_LOCKED'); END");
        }
    }

    public static function uninstall(): void
    {
        foreach (self::targets() as $table => $_) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("DROP TRIGGER IF EXISTS academic_year_lock ON {$table}; DROP FUNCTION IF EXISTS guard_year_{$table}();");
            } else {
                foreach (['INSERT', 'UPDATE', 'DELETE'] as $operation) {
                    DB::unprepared("DROP TRIGGER IF EXISTS year_lock_{$table}_{$operation}");
                }
            }
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS academic_year_lock ON academic_years; DROP FUNCTION IF EXISTS guard_locked_academic_year(); DROP FUNCTION IF EXISTS assert_academic_year_unlocked(bigint);');
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS year_lock_metadata; DROP TRIGGER IF EXISTS year_lock_delete;');
        }
    }
}
