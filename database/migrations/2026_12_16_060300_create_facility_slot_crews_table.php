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
        Schema::create('facility_slot_crews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_id');
            $table->date('slot_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreignId('facility_guide_id')->nullable();
            $table->foreignId('facility_boatman_id')->nullable();
            $table->foreignId('facility_boat_id')->nullable();
            $table->timestamps();

            $table->unique(['facility_id', 'slot_date', 'starts_at', 'ends_at'], 'facility_slot_crews_slot_unique');
            $table->index(['property_id', 'slot_date']);
            $table->index(['facility_guide_id', 'property_id']);
            $table->index(['facility_boatman_id', 'property_id']);
            $table->index(['facility_boat_id', 'property_id']);

            $table->foreign(['facility_id', 'property_id'], 'facility_slot_crews_facility_foreign')->references(['id', 'property_id'])->on('facilities')->cascadeOnDelete();
            $table->foreign(['facility_guide_id', 'property_id'], 'facility_slot_crews_guide_foreign')->references(['id', 'property_id'])->on('facility_guides')->restrictOnDelete();
            $table->foreign(['facility_boatman_id', 'property_id'], 'facility_slot_crews_boatman_foreign')->references(['id', 'property_id'])->on('facility_guides')->restrictOnDelete();
            $table->foreign(['facility_boat_id', 'property_id'], 'facility_slot_crews_boat_foreign')->references(['id', 'property_id'])->on('facility_boats')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE facility_slot_crews
            ADD CONSTRAINT facility_slot_crews_times_check CHECK (ends_at > starts_at),
            ADD CONSTRAINT facility_slot_crews_someone_check CHECK (facility_guide_id IS NOT NULL OR facility_boatman_id IS NOT NULL OR facility_boat_id IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_slot_crews');
    }
};
