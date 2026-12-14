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
        Schema::create('ar_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('folio_id')->nullable();
            $table->unsignedBigInteger('credit_for_invoice_id')->nullable();
            $table->string('type', 20);
            $table->string('number', 50);
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('reason', 500)->nullable();
            $table->string('status', 20);
            // The issued values: who is billed and what for, as printed.
            $table->jsonb('document');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'ar_invoices_id_property_id_unique');
            $table->index(['property_id', 'issued_on']);
            $table->index(['company_id', 'status']);
            $table->index('credit_for_invoice_id');
        });

        DB::statement('ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_company_foreign FOREIGN KEY (company_id, property_id) REFERENCES companies (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_folio_foreign FOREIGN KEY (folio_id, property_id) REFERENCES folios (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_credit_for_foreign FOREIGN KEY (credit_for_invoice_id) REFERENCES ar_invoices (id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_type_check CHECK (type IN ('invoice', 'credit_note'))");
        DB::statement("ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_status_check CHECK (status IN ('open', 'settled', 'void'))");
        DB::statement("ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_shape_check CHECK (
            (type = 'invoice' AND amount > 0 AND credit_for_invoice_id IS NULL AND due_on IS NOT NULL AND reason IS NULL)
            OR (type = 'credit_note' AND amount < 0 AND credit_for_invoice_id IS NOT NULL AND folio_id IS NULL AND due_on IS NULL AND reason IS NOT NULL AND btrim(reason) <> '')
        )");
        DB::statement('ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_credit_for_check CHECK (credit_for_invoice_id IS NULL OR credit_for_invoice_id <> id)');
        DB::statement("ALTER TABLE ar_invoices ADD CONSTRAINT ar_invoices_credit_note_status_check CHECK (type <> 'credit_note' OR status <> 'open')");

        DB::statement("CREATE UNIQUE INDEX ar_invoices_number_unique ON ar_invoices (property_id, type, number) WHERE status <> 'void'");
        DB::statement("CREATE UNIQUE INDEX ar_invoices_folio_unique ON ar_invoices (folio_id) WHERE type = 'invoice' AND status <> 'void'");
    }

    public function down(): void
    {
        Schema::dropIfExists('ar_invoices');
    }
};
