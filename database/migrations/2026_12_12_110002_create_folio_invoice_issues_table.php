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
        Schema::create('folio_invoice_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('folio_id')->constrained()->restrictOnDelete();
            $table->string('invoice_number');
            $table->timestampTz('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['property_id', 'invoice_number']);
            $table->index(['property_id', 'folio_id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION folio_invoice_issues_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'folio_invoice_issues is append-only and cannot be updated or deleted';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER folio_invoice_issues_no_update_delete
                BEFORE UPDATE OR DELETE ON folio_invoice_issues
                FOR EACH ROW EXECUTE FUNCTION folio_invoice_issues_immutable();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS folio_invoice_issues_no_update_delete ON folio_invoice_issues;');
        DB::unprepared('DROP FUNCTION IF EXISTS folio_invoice_issues_immutable();');
        Schema::dropIfExists('folio_invoice_issues');
    }
};
