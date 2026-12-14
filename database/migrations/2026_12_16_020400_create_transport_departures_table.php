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
        Schema::create('transport_departures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('transport_route_id');
            $table->string('direction', 3);
            $table->time('leaves_at', 0);
            $table->time('arrives_at', 0);
            $table->string('pickup_point', 150)->nullable();
            $table->integer('seats')->nullable();
            $table->foreignId('charge_item_id')->nullable();
            $table->foreignId('default_vehicle_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['id', 'property_id']);
            $table->unique(['transport_route_id', 'direction', 'leaves_at'], 'transport_departures_route_direction_time_unique');
            $table->index(['property_id', 'active', 'leaves_at']);
            $table->index('charge_item_id');
            $table->index('default_vehicle_id');

            $table->foreign(['transport_route_id', 'property_id'], 'transport_departures_route_foreign')->references(['id', 'property_id'])->on('transport_routes')->restrictOnDelete();
            $table->foreign(['charge_item_id', 'property_id'], 'transport_departures_charge_item_foreign')->references(['id', 'property_id'])->on('charge_items')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE transport_departures ADD CONSTRAINT transport_departures_vehicle_foreign FOREIGN KEY (default_vehicle_id, property_id) REFERENCES transport_vehicles (id, property_id) ON DELETE SET NULL (default_vehicle_id)');
        DB::statement("ALTER TABLE transport_departures ADD CONSTRAINT transport_departures_direction_check CHECK (direction IN ('in', 'out'))");
        DB::statement('ALTER TABLE transport_departures ADD CONSTRAINT transport_departures_time_order_check CHECK (arrives_at > leaves_at)');
        DB::statement('ALTER TABLE transport_departures ADD CONSTRAINT transport_departures_seats_check CHECK (seats IS NULL OR seats > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_departures');
    }
};
