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
        Schema::ensureExtensionExists('btree_gist');

        Schema::create('room_owner_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('unit_owner_id');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->decimal('owner_share_percent', 5, 2);
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'room_owner_contracts_id_property_id_unique');
            $table->index(['property_id', 'unit_owner_id']);
            $table->index(['property_id', 'room_id']);
            $table->index('unit_owner_id');
        });

        // Room and owner must belong to the contract's property, not only exist.
        DB::statement('ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_room_foreign FOREIGN KEY (room_id, property_id) REFERENCES rooms (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_owner_foreign FOREIGN KEY (unit_owner_id, property_id) REFERENCES unit_owners (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        DB::statement('ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_share_check CHECK (owner_share_percent >= 0 AND owner_share_percent <= 100)');
        // Both ends are inclusive, and a null end is open-ended, so a room never has two owners on one night.
        DB::statement("ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_no_overlap EXCLUDE USING gist (room_id WITH =, daterange(starts_on, ends_on, '[]') WITH &&)");
    }

    public function down(): void
    {
        Schema::dropIfExists('room_owner_contracts');
    }
};
