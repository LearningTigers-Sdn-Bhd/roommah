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
        Schema::create('ar_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('amount', 12, 2);
            $table->date('received_on');
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('receipt_number', 50);
            $table->string('idempotency_key', 100);
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'receipt_number']);
            $table->unique(['property_id', 'idempotency_key']);
            $table->index(['company_id', 'received_on']);
            $table->index('payment_method_id');
        });

        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_company_foreign FOREIGN KEY (company_id, property_id) REFERENCES companies (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_method_foreign FOREIGN KEY (payment_method_id, property_id) REFERENCES payment_methods (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_void_check CHECK ((voided_at IS NULL) = (voided_by IS NULL))');

        Schema::create('ar_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('ar_payment_id');
            $table->unsignedBigInteger('ar_invoice_id');
            $table->decimal('amount', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->index('ar_payment_id');
            $table->index('ar_invoice_id');
        });

        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_payment_foreign FOREIGN KEY (ar_payment_id) REFERENCES ar_payments (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_invoice_foreign FOREIGN KEY (ar_invoice_id) REFERENCES ar_invoices (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_reversal_check CHECK (
            (reversed_at IS NULL) = (reversed_by IS NULL)
            AND (reversed_at IS NULL OR (reversal_reason IS NOT NULL AND btrim(reversal_reason) <> \'\'))
        )');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION ar_allocations_same_property() RETURNS trigger AS $$
            BEGIN
                IF (SELECT property_id FROM ar_payments WHERE id = NEW.ar_payment_id)
                   <> (SELECT property_id FROM ar_invoices WHERE id = NEW.ar_invoice_id) THEN
                    RAISE EXCEPTION 'ar_allocations must join a payment and invoice of the same property';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER ar_allocations_same_property BEFORE INSERT OR UPDATE ON ar_allocations FOR EACH ROW EXECUTE FUNCTION ar_allocations_same_property()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS ar_allocations_same_property ON ar_allocations');
        DB::statement('DROP FUNCTION IF EXISTS ar_allocations_same_property()');
        Schema::dropIfExists('ar_allocations');
        Schema::dropIfExists('ar_payments');
    }
};
