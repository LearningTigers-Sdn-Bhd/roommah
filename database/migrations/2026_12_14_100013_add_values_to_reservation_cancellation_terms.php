<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A saved term needs the same amount and percent a live policy has, so a fixed-amount or percentage cancellation is
 * copied faithfully for the guest who was promised it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation_cancellation_terms', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->nullable()->after('charge_mode');
            $table->decimal('percent', 5, 2)->nullable()->after('amount');
        });

        DB::statement("ALTER TABLE reservation_cancellation_terms ADD CONSTRAINT cancellation_terms_values_check CHECK (
            (charge_mode = 'free' AND amount IS NULL AND percent IS NULL)
            OR (charge_mode = 'fixed_amount' AND percent IS NULL)
            OR (charge_mode = 'percentage' AND amount IS NULL)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservation_cancellation_terms DROP CONSTRAINT cancellation_terms_values_check');

        Schema::table('reservation_cancellation_terms', function (Blueprint $table): void {
            $table->dropColumn(['amount', 'percent']);
        });
    }
};
