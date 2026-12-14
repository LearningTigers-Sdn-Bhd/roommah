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
        Schema::create('transport_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('mode', 10);
            $table->string('name', 60);
            $table->string('registration', 30)->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'transport_vehicles_id_property_id_unique');
            $table->index(['property_id', 'mode', 'active']);
        });

        DB::statement('CREATE UNIQUE INDEX transport_vehicles_property_mode_name_unique ON transport_vehicles (property_id, mode, lower(name))');
        DB::statement("ALTER TABLE transport_vehicles ADD CONSTRAINT transport_vehicles_mode_check CHECK (mode IN ('boat', 'road'))");
        DB::statement('ALTER TABLE transport_vehicles ADD CONSTRAINT transport_vehicles_seats_check CHECK (seats IS NULL OR seats > 0)');
        DB::statement("ALTER TABLE transport_vehicles ADD CONSTRAINT transport_vehicles_name_check CHECK (name = btrim(name) AND name <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_vehicles');
    }
};
