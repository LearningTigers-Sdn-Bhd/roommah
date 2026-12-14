<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_invoice_submissions', function (Blueprint $table): void {
            // No foreign key: ar_invoice_records is a view over the City ledger tables, and a view cannot be referenced.
            $table->unsignedBigInteger('ar_invoice_id')->nullable()->index();
        });

        DB::statement('ALTER TABLE e_invoice_submissions DROP CONSTRAINT e_invoice_submissions_scope_check');
        DB::statement(<<<'SQL'
            ALTER TABLE e_invoice_submissions
                ADD CHECK (scope IN ('folio', 'monthly', 'credit_note', 'city_ledger')),
                ADD CHECK ((scope = 'city_ledger') = (ar_invoice_id IS NOT NULL))
            SQL);

        // One live e-invoice per City ledger invoice, as for a folio.
        DB::statement("CREATE UNIQUE INDEX e_invoice_submissions_one_live_city_ledger ON e_invoice_submissions (ar_invoice_id) WHERE scope = 'city_ledger' AND status IN ('pending', 'submitted', 'valid')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS e_invoice_submissions_one_live_city_ledger');
        DB::statement("DELETE FROM e_invoice_submissions WHERE scope = 'city_ledger'");
        DB::statement('ALTER TABLE e_invoice_submissions DROP CONSTRAINT IF EXISTS e_invoice_submissions_scope_check');
        DB::statement("ALTER TABLE e_invoice_submissions ADD CHECK (scope IN ('folio', 'monthly', 'credit_note'))");
        DB::statement('ALTER TABLE e_invoice_submissions DROP CONSTRAINT IF EXISTS e_invoice_submissions_ar_invoice_id_check');
        Schema::table('e_invoice_submissions', function (Blueprint $table): void {
            $table->dropColumn('ar_invoice_id');
        });
    }
};
