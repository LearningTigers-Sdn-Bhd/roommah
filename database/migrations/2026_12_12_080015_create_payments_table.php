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
        DB::statement('ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('folio_id');
            $table->unsignedBigInteger('payment_method_id');
            $table->decimal('amount', 12, 2);
            $table->string('purpose', 30);
            $table->string('status', 20);
            $table->string('reference', 100)->nullable();
            $table->date('received_on');
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('refund_of_id')->nullable();
            $table->string('refund_reason', 255)->nullable();
            $table->boolean('voided')->default(false);
            $table->string('receipt_number', 40)->nullable();
            $table->unsignedBigInteger('folio_line_id')->unique();
            $table->unsignedBigInteger('surcharge_line_id')->nullable()->unique();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'payments_id_property_id_unique');
            $table->unique(['property_id', 'receipt_number']);
            $table->index(['property_id', 'received_on']);
            $table->index('folio_id');
            $table->index('payment_method_id');
            $table->index('refund_of_id');
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_folio_foreign FOREIGN KEY (folio_id, property_id) REFERENCES folios (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_payment_method_foreign FOREIGN KEY (payment_method_id, property_id) REFERENCES payment_methods (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_of_foreign FOREIGN KEY (refund_of_id, property_id) REFERENCES payments (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_folio_line_foreign FOREIGN KEY (folio_line_id, property_id) REFERENCES folio_lines (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_surcharge_line_foreign FOREIGN KEY (surcharge_line_id, property_id) REFERENCES folio_lines (id, property_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_purpose_check CHECK (purpose IN ('advance', 'settlement', 'security_deposit'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('pending', 'completed', 'failed'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_receipt_check CHECK ((refund_of_id IS NULL) = (receipt_number IS NOT NULL))');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_surcharge_check CHECK (refund_of_id IS NULL OR surcharge_line_id IS NULL)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_of_check CHECK (refund_of_id IS NULL OR refund_of_id <> id)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_reference_check CHECK (reference IS NULL OR (reference = btrim(reference) AND reference <> ''))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_only_check CHECK (refund_of_id IS NOT NULL OR (refund_reason IS NULL AND voided = false))');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_refund_reason_check CHECK (refund_reason IS NULL OR (refund_reason = btrim(refund_reason) AND refund_reason <> ''))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_notes_check CHECK (notes IS NULL OR (notes = btrim(notes) AND notes <> ''))");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION payments_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'payments are immutable: record a refund instead';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER payments_immutable BEFORE UPDATE OR DELETE ON payments FOR EACH ROW EXECUTE FUNCTION payments_immutable()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS payments_immutable ON payments');
        DB::statement('DROP FUNCTION IF EXISTS payments_immutable()');
        Schema::dropIfExists('payments');
        DB::statement('ALTER TABLE payment_methods DROP CONSTRAINT IF EXISTS payment_methods_id_property_id_unique');
    }
};
