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
        Schema::create('transport_departure_crew', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id');
            $table->foreignId('transport_departure_id');
            $table->foreignId('transport_crew_id');
            $table->boolean('in_charge')->default(false);
            $table->timestamps();

            $table->unique(['transport_departure_id', 'transport_crew_id'], 'transport_departure_crew_member_unique');
            $table->index('transport_crew_id');

            $table->foreign(['transport_departure_id', 'property_id'], 'transport_departure_crew_parent_foreign')->references(['id', 'property_id'])->on('transport_departures')->cascadeOnDelete();
            $table->foreign(['transport_crew_id', 'property_id'], 'transport_departure_crew_member_foreign')->references(['id', 'property_id'])->on('transport_crew')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX transport_departure_crew_one_in_charge_unique ON transport_departure_crew (transport_departure_id) WHERE in_charge');
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_departure_crew');
    }
};
