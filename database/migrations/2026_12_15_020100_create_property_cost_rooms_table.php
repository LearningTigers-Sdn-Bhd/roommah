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
        // Rows exist only for costs with scope chosen_units. The Action checks that at least one row exists.
        Schema::create('property_cost_rooms', function (Blueprint $table): void {
            $table->unsignedBigInteger('property_cost_id');
            $table->unsignedBigInteger('room_id');
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();

            $table->primary(['property_cost_id', 'room_id']);
            $table->index('room_id');
            $table->index('property_id');
        });

        DB::statement('ALTER TABLE property_cost_rooms ADD CONSTRAINT property_cost_rooms_cost_foreign FOREIGN KEY (property_cost_id, property_id) REFERENCES property_costs (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE property_cost_rooms ADD CONSTRAINT property_cost_rooms_room_foreign FOREIGN KEY (room_id, property_id) REFERENCES rooms (id, property_id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        Schema::dropIfExists('property_cost_rooms');
    }
};
