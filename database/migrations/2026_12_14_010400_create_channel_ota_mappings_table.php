<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One OTA line (room, rate and guest count) mapped to one occupancy of a rate plan and room type pair. One plan
     * occupancy may take several OTA lines, which Channex allows. `is_primary` and `rate_type` follow the adapter's
     * `rate_params`: Booking.com, Agoda and Expedia flag a primary line, Hostelworld names a rate type.
     */
    public function up(): void
    {
        Schema::create('channel_ota_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_rate_plan_mapping_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('occupancy');
            $table->string('ota_room_code', 40);
            $table->string('ota_rate_code', 40);
            $table->boolean('is_primary')->nullable();
            $table->string('rate_type', 40)->nullable();
            $table->timestamps();

            $table->unique(['channel_connection_id', 'ota_room_code', 'ota_rate_code', 'occupancy'], 'channel_ota_mappings_line_unique');
            $table->index(['channel_rate_plan_mapping_id']);
        });

        DB::statement('ALTER TABLE channel_ota_mappings ADD CONSTRAINT channel_ota_mappings_occupancy_check CHECK (occupancy BETWEEN 1 AND 50)');
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_ota_mappings');
    }
};
