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
        Schema::create('unit_transport_legs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('reservation_unit_id');
            $table->string('mode', 10);
            $table->string('direction', 3);
            $table->unsignedSmallInteger('part')->default(1);
            $table->string('charge_type', 20);
            $table->unsignedBigInteger('transport_route_id')->nullable();
            // A road leg's pick-up time. A boat leg's time is the unit's arrival or departure time.
            $table->time('pickup_time', 0)->nullable();
            $table->string('flight_number', 10)->nullable();
            $table->unsignedSmallInteger('bags')->nullable();
            $table->string('note', 200)->nullable();
            $table->string('handover_note', 200)->nullable();
            $table->timestamp('ticked_at')->nullable();
            $table->foreignId('ticked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'unit_transport_legs_id_property_id_unique');
            $table->unique(['reservation_unit_id', 'mode', 'direction', 'part'], 'unit_transport_legs_unit_mode_direction_part_unique');
            $table->index(['property_id', 'mode', 'direction']);
            $table->index('transport_route_id');
        });

        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_unit_foreign FOREIGN KEY (reservation_unit_id, property_id) REFERENCES reservation_units (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_route_foreign FOREIGN KEY (transport_route_id, property_id) REFERENCES transport_routes (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_mode_check CHECK (mode IN ('boat', 'road'))");
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_direction_check CHECK (direction IN ('in', 'out'))");
        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_part_check CHECK (part BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_bags_check CHECK (bags IS NULL OR bags <= 99)');
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_road_only_check CHECK (mode = 'road' OR (part = 1 AND handover_note IS NULL AND pickup_time IS NULL AND flight_number IS NULL AND bags IS NULL))");
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_charge_type_check CHECK ((mode = 'road' AND charge_type IN ('per_person', 'private', 'included') AND transport_route_id IS NOT NULL AND pickup_time IS NOT NULL) OR (mode = 'boat' AND charge_type IN ('per_person', 'private', 'own') AND (charge_type = 'private' OR transport_route_id IS NULL)))");

        Schema::create('unit_transport_leg_add_ons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_transport_leg_id')->constrained('unit_transport_legs')->cascadeOnDelete();
            $table->foreignId('unit_add_on_id')->constrained('unit_add_ons')->cascadeOnDelete();
            $table->timestamps();

            $table->unique('unit_add_on_id');
            $table->index('unit_transport_leg_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_transport_leg_add_ons');
        Schema::dropIfExists('unit_transport_legs');
    }
};
