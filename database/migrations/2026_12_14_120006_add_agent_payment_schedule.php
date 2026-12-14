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
        Schema::table('property_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('agent_deposit_percent')->default(50);
            $table->unsignedSmallInteger('agent_deposit_hours')->default(72);
            $table->unsignedSmallInteger('agent_full_payment_days')->default(30);
        });

        DB::statement('ALTER TABLE property_settings ADD CONSTRAINT property_settings_agent_terms_check CHECK (
            agent_deposit_percent BETWEEN 1 AND 100
            AND agent_deposit_hours BETWEEN 1 AND 8760
            AND agent_full_payment_days BETWEEN 1 AND 365
        )');

        Schema::table('reservations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('deposit_percent')->nullable();
            $table->timestamp('deposit_due_at')->nullable();
            $table->timestamp('full_payment_due_at')->nullable();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_payment_schedule_check CHECK (
            (deposit_percent IS NULL) = (deposit_due_at IS NULL)
            AND (full_payment_due_at IS NULL OR deposit_due_at IS NOT NULL)
        )');
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_deposit_percent_check CHECK (deposit_percent IS NULL OR deposit_percent BETWEEN 1 AND 100)');

        // A cancellation the company asked for after its free cut-off, answered by staff.
        Schema::table('reservations', function (Blueprint $table): void {
            $table->timestamp('cancellation_resolved_at')->nullable();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_cancellation_resolved_check CHECK (cancellation_resolved_at IS NULL OR cancellation_requested_at IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_cancellation_resolved_check');

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn('cancellation_resolved_at');
        });

        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_deposit_percent_check');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_payment_schedule_check');

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn(['deposit_percent', 'deposit_due_at', 'full_payment_due_at']);
        });

        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_agent_terms_check');

        Schema::table('property_settings', function (Blueprint $table): void {
            $table->dropColumn(['agent_deposit_percent', 'agent_deposit_hours', 'agent_full_payment_days']);
        });
    }
};
