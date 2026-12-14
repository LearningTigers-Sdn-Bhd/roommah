<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array ENTRIES = ['invoice', 'payment', 'allocation'];

    public function up(): void
    {
        Schema::create('ar_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            foreach (self::ENTRIES as $entry) {
                $table->unsignedBigInteger($entry.'_id')->nullable()->unique();
                $table->foreign([$entry.'_id', 'property_id'])->references(['id', 'property_id'])->on("ar_{$entry}s")->restrictOnDelete();
            }
            $table->date('posted_on');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->string('reason', 500)->nullable();
            $table->index(['property_id', 'posted_on']);
        });

        DB::statement("ALTER TABLE ar_reversals ADD CHECK (num_nonnulls(invoice_id, payment_id, allocation_id) = 1),
            ADD CHECK (allocation_id IS NULL OR (reason IS NOT NULL AND btrim(reason) <> ''))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_ar_edit() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'AR entries are immutable. Post a reversal instead.';
            END;
            $$ LANGUAGE plpgsql;
            SQL);

        foreach ([...self::ENTRIES, 'reversal'] as $entry) {
            DB::statement("CREATE TRIGGER ar_{$entry}s_immutable BEFORE UPDATE OR DELETE ON ar_{$entry}s FOR EACH ROW EXECUTE FUNCTION reject_ar_edit()");
        }

        $this->createRecordViews();
        $this->guardFolio();
    }

    // Scalar subqueries keep these views insertable and let FOR UPDATE lock the original row.
    private function createRecordViews(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW ar_payment_records AS
            SELECT p.*,
                (SELECT created_at FROM ar_reversals WHERE payment_id = p.id) AS voided_at,
                (SELECT created_by FROM ar_reversals WHERE payment_id = p.id) AS voided_by,
                (SELECT posted_on FROM ar_reversals WHERE payment_id = p.id) AS voided_on
            FROM ar_payments p;

            CREATE VIEW ar_allocation_records AS
            SELECT a.*,
                (SELECT created_at FROM ar_reversals WHERE allocation_id = a.id) AS reversed_at,
                (SELECT posted_on FROM ar_reversals WHERE allocation_id = a.id) AS reversed_on
            FROM ar_allocations a;

            CREATE VIEW ar_invoice_records AS
            SELECT i.*, (SELECT posted_on FROM ar_reversals WHERE invoice_id = i.id) AS voided_on,
                CASE
                    WHEN EXISTS (SELECT FROM ar_reversals WHERE invoice_id = i.id) THEN 'void'
                    WHEN i.type = 'credit_note' THEN 'settled'
                    WHEN i.amount + COALESCE((SELECT SUM(c.amount) FROM ar_invoices c
                        WHERE c.credit_for_invoice_id = i.id AND NOT EXISTS (SELECT FROM ar_reversals WHERE invoice_id = c.id)), 0)
                        = COALESCE((SELECT SUM(a.amount) FROM ar_allocation_records a
                            WHERE a.ar_invoice_id = i.id AND a.reversed_on IS NULL), 0) THEN 'settled'
                    ELSE 'open'
                END AS status
            FROM ar_invoices i;
            SQL);
    }

    private function guardFolio(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION guard_ar_folio() RETURNS trigger AS $$
            BEGIN
                PERFORM id FROM folios WHERE id = NEW.folio_id AND property_id = NEW.property_id FOR UPDATE;
                IF EXISTS (SELECT FROM ar_invoice_records WHERE folio_id = NEW.folio_id AND voided_on IS NULL) THEN
                    RAISE EXCEPTION 'The folio already has a live invoice.' USING ERRCODE = '23505';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER ar_invoices_folio_unique BEFORE INSERT ON ar_invoices
                FOR EACH ROW WHEN (NEW.folio_id IS NOT NULL) EXECUTE FUNCTION guard_ar_folio();
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER ar_invoices_folio_unique ON ar_invoices');
        DB::statement('DROP FUNCTION guard_ar_folio()');
        foreach (self::ENTRIES as $entry) {
            DB::statement("DROP VIEW ar_{$entry}_records");
            DB::statement("DROP TRIGGER ar_{$entry}s_immutable ON ar_{$entry}s");
        }
        Schema::dropIfExists('ar_reversals');
        DB::statement('DROP FUNCTION reject_ar_edit()');
    }
};
