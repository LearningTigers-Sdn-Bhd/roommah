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
        Schema::table('unit_transport_legs', function (Blueprint $table): void {
            $table->foreignId('transport_departure_id')->nullable();
            $table->foreignId('transport_run_id')->nullable();
            $table->index(['transport_departure_id', 'property_id'], 'unit_transport_legs_departure_property_index');
            $table->index(['transport_run_id', 'property_id']);
            $table->foreign(['transport_departure_id', 'property_id'], 'unit_transport_legs_departure_foreign')->references(['id', 'property_id'])->on('transport_departures')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_run_foreign FOREIGN KEY (transport_run_id, property_id) REFERENCES transport_runs (id, property_id) ON DELETE SET NULL (transport_run_id)');

        // Slice 2 allowed per-person boat legs before departures existed. Keep those rows, but require a departure on every new or updated scheduled leg.
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_departure_check CHECK (
            (mode = 'boat' AND charge_type = 'per_person') = (transport_departure_id IS NOT NULL)
            AND (mode <> 'boat' OR charge_type <> 'own' OR transport_run_id IS NULL)
        ) NOT VALID");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_departure_check');
        Schema::table('unit_transport_legs', function (Blueprint $table): void {
            $table->dropForeign('unit_transport_legs_departure_foreign');
            $table->dropForeign('unit_transport_legs_run_foreign');
            $table->dropColumn(['transport_departure_id', 'transport_run_id']);
        });
    }
};
