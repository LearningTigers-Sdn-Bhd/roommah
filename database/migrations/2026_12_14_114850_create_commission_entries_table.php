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
        Schema::create('commission_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('service', 30)->nullable();
            $table->decimal('base_amount', 12, 2)->nullable();
            $table->decimal('rate', 5, 2)->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('business_date');
            $table->date('due_date');
            $table->foreignId('gateway_payment_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('gateway_refund_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reverses_entry_id')->nullable()->unique();
            $table->string('idempotency_key')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['property_id', 'idempotency_key']);
            $table->unique(['id', 'property_id']);
            $table->foreign(['reverses_entry_id', 'property_id'])->references(['id', 'property_id'])->on('commission_entries')->restrictOnDelete();
            $table->index(['property_id', 'due_date']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE commission_entries
                ADD CHECK (type IN ('collected', 'refunded', 'refund_fee', 'commission', 'adjustment', 'carried_forward')),
                ADD CHECK (amount <> 0),
                ADD CHECK (reverses_entry_id IS NULL OR reverses_entry_id <> id),
                ADD CHECK ((type = 'commission' AND service IS NOT NULL AND service IN ('booking_engine', 'channel_manager') AND base_amount IS NOT NULL AND rate IS NOT NULL AND rate BETWEEN 0 AND 100) OR (type <> 'commission' AND service IS NULL AND base_amount IS NULL AND rate IS NULL)),
                ADD CHECK (type NOT IN ('collected', 'refunded', 'refund_fee', 'commission') OR reservation_id IS NOT NULL),
                ADD CHECK (type <> 'collected' OR gateway_payment_id IS NOT NULL),
                ADD CHECK (type NOT IN ('refunded', 'refund_fee') OR gateway_refund_id IS NOT NULL),
                ADD CHECK (type = 'adjustment' OR idempotency_key IS NOT NULL),
                ADD CHECK (btrim(idempotency_key) <> ''),
                ADD CHECK (type <> 'adjustment' OR (reason IS NOT NULL AND btrim(reason) <> ''))
            SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION commission_entries_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'commission_entries is an immutable ledger: post a reversal entry instead';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER commission_entries_immutable BEFORE UPDATE OR DELETE ON commission_entries FOR EACH ROW EXECUTE FUNCTION commission_entries_immutable()');
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_entries');
        DB::statement('DROP FUNCTION IF EXISTS commission_entries_immutable()');
    }
};
