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
        // Composite keys keep a route's fares inside its own property.
        DB::statement('ALTER TABLE charge_items ADD CONSTRAINT charge_items_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('transport_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('mode', 10);
            $table->string('name', 60);
            $table->string('place', 120);
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->unsignedBigInteger('per_person_charge_item_id')->nullable();
            $table->unsignedBigInteger('private_charge_item_id')->nullable();
            $table->unsignedBigInteger('default_vehicle_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'property_id'], 'transport_routes_id_property_id_unique');
            $table->index(['property_id', 'mode', 'active']);
        });

        DB::statement('CREATE UNIQUE INDEX transport_routes_property_mode_name_unique ON transport_routes (property_id, mode, lower(name)) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_per_person_foreign FOREIGN KEY (per_person_charge_item_id, property_id) REFERENCES charge_items (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_private_foreign FOREIGN KEY (private_charge_item_id, property_id) REFERENCES charge_items (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_vehicle_foreign FOREIGN KEY (default_vehicle_id, property_id) REFERENCES transport_vehicles (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_mode_check CHECK (mode IN ('boat', 'road'))");
        DB::statement('ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_seats_check CHECK (seats IS NULL OR seats > 0)');
        DB::statement("ALTER TABLE transport_routes ADD CONSTRAINT transport_routes_name_check CHECK (name = btrim(name) AND name <> '' AND place = btrim(place) AND place <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_routes');
        DB::statement('ALTER TABLE charge_items DROP CONSTRAINT charge_items_id_property_id_unique');
    }
};
