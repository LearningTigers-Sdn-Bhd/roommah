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
        Schema::create('payment_proofs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('ar_invoice_id')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('reference', 100)->nullable();
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('status', 20)->default('submitted');
            $table->string('reject_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->unsignedBigInteger('ar_payment_id')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status']);
            $table->index(['reservation_id', 'status']);
            $table->index(['company_id', 'status']);
        });

        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_reservation_foreign FOREIGN KEY (reservation_id, property_id) REFERENCES reservations (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_company_foreign FOREIGN KEY (company_id, property_id) REFERENCES companies (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_invoice_foreign FOREIGN KEY (ar_invoice_id, property_id) REFERENCES ar_invoices (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_bank_account_foreign FOREIGN KEY (bank_account_id) REFERENCES property_bank_accounts (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_ar_payment_foreign FOREIGN KEY (ar_payment_id) REFERENCES ar_payments (id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_status_check CHECK (status IN ('submitted', 'accepted', 'rejected'))");
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_subject_check CHECK (reservation_id IS NOT NULL OR company_id IS NOT NULL)');
        DB::statement('ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_invoice_company_check CHECK (ar_invoice_id IS NULL OR company_id IS NOT NULL)');
        DB::statement("ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_accepted_check CHECK (status <> 'accepted' OR (payment_id IS NOT NULL OR ar_payment_id IS NOT NULL))");
        DB::statement("ALTER TABLE payment_proofs ADD CONSTRAINT payment_proofs_rejected_check CHECK (status <> 'rejected' OR (reject_reason IS NOT NULL AND btrim(reject_reason) <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_proofs');
    }
};
