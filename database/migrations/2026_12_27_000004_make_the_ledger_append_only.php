<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issued documents and ledger entries cannot be changed, not even by a hand-written UPDATE or
 * DELETE. Corrections are new rows. PostgreSQL refuses TRUNCATE as well. SQLite does not run
 * delete triggers for INSERT OR REPLACE, which is one more reason to use it only for trying out.
 */
return new class extends Migration
{
    private const array APPEND_ONLY = ['payments', 'allocations', 'audit_events'];

    public function up(): void
    {
        match (DB::getDriverName()) {
            'pgsql' => $this->postgres(),
            'sqlite' => $this->sqlite(),
            default => throw new RuntimeException('Duebook supports PostgreSQL and SQLite.'),
        };
    }

    public function down(): void
    {
        // The triggers go away together with their tables.
    }

    private function postgres(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION duebook_refuse_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
            END $$;

            CREATE OR REPLACE FUNCTION duebook_guard_lines() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                parent bigint := CASE WHEN TG_OP = 'DELETE' THEN OLD.invoice_id ELSE NEW.invoice_id END;
            BEGIN
                IF EXISTS (SELECT 1 FROM invoices WHERE status = 'issued' AND (id = parent OR (TG_OP = 'UPDATE' AND id = OLD.invoice_id))) THEN
                    RAISE EXCEPTION 'invoice_lines of an issued invoice cannot change';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END $$;

            CREATE TRIGGER invoices_issued_frozen BEFORE UPDATE OR DELETE ON invoices
                FOR EACH ROW WHEN (OLD.status = 'issued') EXECUTE FUNCTION duebook_refuse_change();
            CREATE TRIGGER invoice_lines_issued_frozen BEFORE INSERT OR UPDATE OR DELETE ON invoice_lines
                FOR EACH ROW EXECUTE FUNCTION duebook_guard_lines();

            CREATE TRIGGER invoices_no_truncate BEFORE TRUNCATE ON invoices EXECUTE FUNCTION duebook_refuse_change();
            CREATE TRIGGER invoice_lines_no_truncate BEFORE TRUNCATE ON invoice_lines EXECUTE FUNCTION duebook_refuse_change();

            ALTER TABLE payments ADD CONSTRAINT payments_amount_positive CHECK (amount_minor > 0);
            ALTER TABLE payments ADD CONSTRAINT payments_refund_has_origin CHECK ((kind = 'payment') = (refund_of_id IS NULL));
            ALTER TABLE allocations ADD CONSTRAINT allocations_amount_not_zero CHECK (amount_minor <> 0);
            ALTER TABLE invoices ADD CONSTRAINT invoices_issued_complete CHECK (
                status = 'draft' OR (number IS NOT NULL AND issue_date IS NOT NULL AND due_date IS NOT NULL AND total_minor > 0)
            );
            ALTER TABLE invoices ADD CONSTRAINT invoices_total_adds_up CHECK (total_minor = subtotal_minor - discount_minor + tax_minor);
            SQL);

        foreach (self::APPEND_ONLY as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION duebook_refuse_change()");
            DB::unprepared("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} EXECUTE FUNCTION duebook_refuse_change()");
        }
    }

    private function sqlite(): void
    {
        foreach (['UPDATE', 'DELETE'] as $event) {
            $suffix = strtolower($event);
            DB::unprepared("CREATE TRIGGER invoices_issued_frozen_{$suffix} BEFORE {$event} ON invoices WHEN OLD.status = 'issued' BEGIN SELECT RAISE(ABORT, 'invoices is append-only'); END");

            foreach (self::APPEND_ONLY as $table) {
                DB::unprepared("CREATE TRIGGER {$table}_append_only_{$suffix} BEFORE {$event} ON {$table} BEGIN SELECT RAISE(ABORT, '{$table} is append-only'); END");
            }
        }

        foreach (['INSERT' => 'NEW.invoice_id', 'UPDATE' => 'OLD.invoice_id, NEW.invoice_id', 'DELETE' => 'OLD.invoice_id'] as $event => $parents) {
            $suffix = strtolower($event);
            DB::unprepared("CREATE TRIGGER invoice_lines_issued_frozen_{$suffix} BEFORE {$event} ON invoice_lines WHEN EXISTS (SELECT 1 FROM invoices WHERE id IN ({$parents}) AND status = 'issued') BEGIN SELECT RAISE(ABORT, 'invoice_lines of an issued invoice cannot change'); END");
        }
    }
};
