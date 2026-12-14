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
        Schema::table('gateway_payments', static function (Blueprint $table): void {
            $table->unsignedBigInteger('booking_hold_id')->nullable()->change();
            $table->foreignId('reservation_unit_id')->nullable();
            $table->foreign(['reservation_unit_id', 'property_id'], 'gateway_payment_stay_foreign')
                ->references(['id', 'property_id'])->on('reservation_units')->restrictOnDelete();
            $table->string('stay_payment_purpose', 20)->nullable();
            $table->char('stay_currency', 3)->nullable();
            $table->index(['property_id', 'reservation_unit_id', 'status']);
        });
        DB::statement("ALTER TABLE gateway_payments ADD CONSTRAINT gateway_payment_target_check CHECK (
            (booking_hold_id IS NOT NULL AND reservation_unit_id IS NULL AND stay_payment_purpose IS NULL AND stay_currency IS NULL)
            OR (booking_hold_id IS NULL AND reservation_unit_id IS NOT NULL AND stay_payment_purpose IS NOT NULL
                AND stay_payment_purpose IN ('advance', 'settlement') AND stay_currency IS NOT NULL AND stay_currency ~ '^[A-Z]{3}$')
        )");
    }

    public function down(): void
    {
        if (DB::table('gateway_payments')->whereNotNull('reservation_unit_id')->exists()) {
            throw new RuntimeException('Cannot remove stay payment history. Apply a forward fix instead.');
        }
        DB::statement('ALTER TABLE gateway_payments DROP CONSTRAINT gateway_payment_target_check');
        Schema::table('gateway_payments', static function (Blueprint $table): void {
            $table->dropForeign('gateway_payment_stay_foreign');
            $table->dropIndex(['property_id', 'reservation_unit_id', 'status']);
            $table->dropColumn(['reservation_unit_id', 'stay_payment_purpose', 'stay_currency']);
            $table->unsignedBigInteger('booking_hold_id')->nullable(false)->change();
        });
    }
};
