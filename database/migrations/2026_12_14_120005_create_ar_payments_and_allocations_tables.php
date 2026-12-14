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
            $table->date('posted_on');
            $table->boolean('auto_allocate')->default(false);
            $table->unique(['id', 'property_id']);
            $table->index(['company_id', 'posted_on']);
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('receipt_number', 50);
            $table->string('idempotency_key', 100);
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'receipt_number']);
            $table->unique(['property_id', 'idempotency_key']);
            $table->index(['company_id', 'received_on']);
            $table->index('payment_method_id');
        });

        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_company_foreign FOREIGN KEY (company_id, property_id) REFERENCES companies (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_method_foreign FOREIGN KEY (payment_method_id, property_id) REFERENCES payment_methods (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_payments ADD CONSTRAINT ar_payments_amount_check CHECK (amount > 0)');

        Schema::create('ar_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->date('posted_on');
            $table->unique(['id', 'property_id']);
            $table->unsignedBigInteger('ar_payment_id');
            $table->unsignedBigInteger('ar_invoice_id');
            $table->decimal('amount', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('ar_payment_id');
            $table->index('ar_invoice_id');
        });

        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_payment_foreign FOREIGN KEY (ar_payment_id, property_id) REFERENCES ar_payments (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_invoice_foreign FOREIGN KEY (ar_invoice_id, property_id) REFERENCES ar_invoices (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE ar_allocations ADD CONSTRAINT ar_allocations_amount_check CHECK (amount > 0)');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION ar_allocations_same_company() RETURNS trigger AS $$
            BEGIN
                IF (SELECT company_id FROM ar_payments WHERE id = NEW.ar_payment_id)
                   <> (SELECT company_id FROM ar_invoices WHERE id = NEW.ar_invoice_id) THEN
                    RAISE EXCEPTION 'ar_allocations must join a payment and invoice of the same company';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER ar_allocations_same_company BEFORE INSERT OR UPDATE ON ar_allocations FOR EACH ROW EXECUTE FUNCTION ar_allocations_same_company()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS ar_allocations_same_company ON ar_allocations');
        DB::statement('DROP FUNCTION IF EXISTS ar_allocations_same_company()');
        Schema::dropIfExists('ar_allocations');
        Schema::dropIfExists('ar_payments');
    }
};
