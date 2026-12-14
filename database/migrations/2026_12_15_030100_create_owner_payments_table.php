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
        // Append only: each row is one thing staff recorded. The newest row of an owner and month is where the payment
        // stands. The link is owner and month, not a statement, so a reissued statement keeps its payment.
        Schema::create('owner_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('unit_owner_id');
            $table->date('month');
            $table->string('status', 12);
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('paid_on')->nullable();
            $table->string('method', 15)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->jsonb('bank_snapshot')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['property_id', 'month', 'unit_owner_id', 'id'], 'owner_payments_lookup');
            $table->index('unit_owner_id');
            $table->index('recorded_by');
        });

        DB::statement('ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_owner_foreign FOREIGN KEY (unit_owner_id, property_id) REFERENCES unit_owners (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_month_check CHECK (month = date_trunc('month', month)::date)");
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_status_check CHECK (status IN ('processing', 'partial', 'paid', 'on_hold', 'failed'))");
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_method_check CHECK (method IS NULL OR method IN ('bank_transfer', 'cash', 'cheque', 'other'))");
        DB::statement('ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_amount_check CHECK (amount IS NULL OR amount > 0)');
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_paid_check CHECK (status NOT IN ('paid', 'partial') OR (amount IS NOT NULL AND paid_on IS NOT NULL))");
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_hold_check CHECK (status <> 'on_hold' OR btrim(coalesce(note, '')) <> '')");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION owner_payments_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'owner_payments rows are never changed or deleted' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER owner_payments_append_only BEFORE UPDATE OR DELETE ON owner_payments FOR EACH ROW EXECUTE FUNCTION owner_payments_append_only()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS owner_payments_append_only ON owner_payments');
        DB::statement('DROP FUNCTION IF EXISTS owner_payments_append_only()');
        Schema::dropIfExists('owner_payments');
    }
};
