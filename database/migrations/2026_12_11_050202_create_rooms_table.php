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
        Schema::create('rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('room_type_id');
            $table->unsignedBigInteger('room_group_id')->nullable();
            $table->string('number', 30);
            $table->string('print_label', 12)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'archived_at', 'position']);
            $table->index(['room_type_id', 'property_id']);
            $table->index(['room_group_id', 'property_id']);
        });

        // The type and the group must belong to the room's property, not only exist.
        DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_id_property_id_unique UNIQUE (id, property_id)');
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_room_type_foreign FOREIGN KEY (room_type_id, property_id) REFERENCES room_types (id, property_id) ON DELETE RESTRICT');
        // Deleting a group only clears the group of its archived rooms.
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_room_group_foreign FOREIGN KEY (room_group_id, property_id) REFERENCES room_groups (id, property_id) ON DELETE SET NULL (room_group_id)');

        DB::statement('CREATE UNIQUE INDEX rooms_active_number_unique ON rooms (property_id, lower(number)) WHERE archived_at IS NULL');
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_number_check CHECK (number = btrim(number) AND number <> '')");
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_print_label_check CHECK (print_label IS NULL OR (print_label = upper(print_label) AND print_label = btrim(print_label) AND print_label <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
        DB::statement('ALTER TABLE room_types DROP CONSTRAINT IF EXISTS room_types_id_property_id_unique');
    }
};
