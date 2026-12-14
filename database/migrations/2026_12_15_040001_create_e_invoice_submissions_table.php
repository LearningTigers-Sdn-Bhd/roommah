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
        Schema::create('e_invoice_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('scope', 20);
            $table->string('type', 2);
            $table->string('status', 20);
            $table->string('submission_key');
            $table->string('document_number', 60);
            $table->foreignId('folio_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('original_submission_id')->nullable()->constrained('e_invoice_submissions')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('lhdn_uuid', 60)->nullable();
            $table->string('lhdn_submission_uid', 60)->nullable();
            $table->char('document_hash', 64);
            $table->decimal('total_amount', 12, 2);
            $table->decimal('tax_amount', 12, 2);
            $table->string('currency', 3);
            $table->jsonb('document_snapshot');
            $table->jsonb('buyer_snapshot')->nullable();
            $table->jsonb('rejection_reasons')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('send_started_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'submission_key']);
            $table->unique(['property_id', 'document_number']);
            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'status']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE e_invoice_submissions
                ADD CHECK (scope IN ('folio', 'monthly', 'credit_note')),
                ADD CHECK (type IN ('01', '02', '04')),
                ADD CHECK (status IN ('pending', 'submitted', 'valid', 'invalid', 'cancelled')),
                ADD CHECK (total_amount >= 0 AND tax_amount >= 0),
                ADD CHECK ((scope = 'folio') = (folio_id IS NOT NULL)),
                ADD CHECK (scope <> 'credit_note' OR original_submission_id IS NOT NULL),
                ADD CHECK (status <> 'valid' OR (lhdn_uuid IS NOT NULL AND validated_at IS NOT NULL)),
                ADD CHECK (status <> 'cancelled' OR cancelled_at IS NOT NULL)
            SQL);

        // One live e-invoice per folio. A rejected or cancelled one frees the folio.
        DB::statement("CREATE UNIQUE INDEX e_invoice_submissions_one_live_folio ON e_invoice_submissions (folio_id) WHERE scope = 'folio' AND status IN ('pending', 'submitted', 'valid')");
        DB::statement('CREATE UNIQUE INDEX e_invoice_submissions_lhdn_uuid ON e_invoice_submissions (lhdn_uuid) WHERE lhdn_uuid IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('e_invoice_submissions');
    }
};
