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
        Schema::create('room_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['property_id', 'position']);
        });

        DB::statement("ALTER TABLE room_groups ADD CONSTRAINT room_groups_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement('CREATE UNIQUE INDEX room_groups_name_unique ON room_groups (property_id, lower(name))');
        // Composite foreign keys from rooms need a unique target for (id, property_id).
        DB::statement('ALTER TABLE room_groups ADD CONSTRAINT room_groups_id_property_id_unique UNIQUE (id, property_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_groups');
    }
};
