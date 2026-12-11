<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Composite foreign keys need the parent pair to be unique.
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_id_property_id_unique UNIQUE (id, property_id)');
        DB::statement('ALTER TABLE beds ADD CONSTRAINT beds_id_room_id_unique UNIQUE (id, room_id)');

        Schema::create('room_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('bed_id')->nullable();
            $table->string('reason', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'ends_on']);
            $table->index(['room_id', 'completed_at']);
            $table->index(['bed_id', 'completed_at']);
            $table->index('created_by');
        });

        // The room must belong to the block's property, and a bed must belong to that room.
        DB::statement('ALTER TABLE room_blocks ADD CONSTRAINT room_blocks_room_foreign FOREIGN KEY (room_id, property_id) REFERENCES rooms (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE room_blocks ADD CONSTRAINT room_blocks_bed_foreign FOREIGN KEY (bed_id, room_id) REFERENCES beds (id, room_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE room_blocks ADD CONSTRAINT room_blocks_reason_check CHECK (reason IN ('maintenance', 'owner_use', 'out_of_order', 'other'))");
        DB::statement('ALTER TABLE room_blocks ADD CONSTRAINT room_blocks_dates_check CHECK (ends_on >= starts_on AND ends_on - starts_on <= 364)');
        DB::statement("ALTER TABLE room_blocks ADD CONSTRAINT room_blocks_notes_check CHECK (reason <> 'other' OR (notes IS NOT NULL AND btrim(notes) <> ''))");

        // Open blocks cannot share a night. A whole-room block spans every bed, so it clashes with
        // a block on any bed of the room; two different beds have disjoint integer ranges.
        DB::statement(<<<'SQL'
            ALTER TABLE room_blocks ADD CONSTRAINT room_blocks_no_overlap
            EXCLUDE USING gist (
                int8range(room_id, room_id, '[]') WITH &&,
                int8range(coalesce(bed_id, 0::bigint), coalesce(bed_id, 9223372036854775806::bigint), '[]') WITH &&,
                daterange(starts_on, ends_on, '[]') WITH &&
            ) WHERE (completed_at IS NULL)
            SQL);

        // A property created before blocks existed receives rooms.block without regaining anything.
        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('room_blocks');
        DB::statement('ALTER TABLE beds DROP CONSTRAINT IF EXISTS beds_id_room_id_unique');
        DB::statement('ALTER TABLE rooms DROP CONSTRAINT IF EXISTS rooms_id_property_id_unique');
    }
};
