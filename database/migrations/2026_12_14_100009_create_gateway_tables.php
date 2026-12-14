<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Curlec orders, the webhook events received, and the refunds asked of Curlec. A gateway attempt is separate from the
 * immutable `payments` row, which is written only once the money is confirmed.
 * See docs/29-booking-engine/04-payment.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_hold_id')->unique()->constrained()->restrictOnDelete();
            $table->string('gateway_account');
            $table->string('mode', 10);
            $table->string('order_id')->unique();
            $table->string('gateway_payment_id')->nullable()->unique();
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);
            $table->string('return_url', 500)->nullable();
            $table->jsonb('gateway_payload')->nullable();
            $table->timestamps();

            $table->index('property_id');
        });

        DB::statement("ALTER TABLE gateway_payments ADD CONSTRAINT gateway_payments_status_check CHECK (status IN ('created', 'paid', 'failed'))");
        DB::statement("ALTER TABLE gateway_payments ADD CONSTRAINT gateway_payments_mode_check CHECK (mode IN ('test', 'live'))");
        DB::statement('ALTER TABLE gateway_payments ADD CONSTRAINT gateway_payments_amount_check CHECK (amount > 0)');

        Schema::create('gateway_events', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway_account');
            $table->string('mode', 10);
            $table->string('event_id');
            $table->string('event_type');
            $table->jsonb('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('unmatched_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway_account', 'mode', 'event_id']);
            $table->index('processed_at');
        });

        DB::statement("ALTER TABLE gateway_events ADD CONSTRAINT gateway_events_mode_check CHECK (mode IN ('test', 'live'))");

        Schema::create('gateway_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gateway_payment_id')->constrained()->restrictOnDelete();
            $table->string('gateway_refund_id')->nullable()->unique();
            $table->string('idempotency_key');
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->string('reason')->nullable();
            $table->string('failure_reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('gateway_payload')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'idempotency_key']);
            $table->index(['gateway_payment_id', 'status']);
        });

        DB::statement("ALTER TABLE gateway_refunds ADD CONSTRAINT gateway_refunds_status_check CHECK (status IN ('pending', 'processed', 'failed'))");
        DB::statement('ALTER TABLE gateway_refunds ADD CONSTRAINT gateway_refunds_amount_check CHECK (amount > 0)');

        Schema::create('gateway_refund_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gateway_refund_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['gateway_refund_id', 'payment_id']);
            $table->index('payment_id');
        });

        DB::statement('ALTER TABLE gateway_refund_parts ADD CONSTRAINT gateway_refund_parts_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_refund_parts');
        Schema::dropIfExists('gateway_refunds');
        Schema::dropIfExists('gateway_events');
        Schema::dropIfExists('gateway_payments');
    }
};
