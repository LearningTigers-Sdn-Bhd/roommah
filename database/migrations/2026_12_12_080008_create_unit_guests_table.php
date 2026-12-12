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
        Schema::create('unit_guests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_unit_id')->constrained('reservation_units')->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained('guests')->restrictOnDelete();
            $table->boolean('is_primary')->default(false);

            $table->unique(['reservation_unit_id', 'guest_id']);
            $table->index('guest_id');
        });

        DB::statement('CREATE UNIQUE INDEX unit_guests_one_primary_per_unit ON unit_guests (reservation_unit_id) WHERE is_primary');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION unit_guests_guard_scope() RETURNS trigger AS $$
            DECLARE
                unit_property_id bigint;
                guest_property_id bigint;
            BEGIN
                SELECT property_id INTO unit_property_id FROM reservation_units WHERE id = NEW.reservation_unit_id;
                SELECT property_id INTO guest_property_id FROM guests WHERE id = NEW.guest_id;

                IF guest_property_id IS DISTINCT FROM unit_property_id THEN
                    RAISE EXCEPTION 'unit_guests.guest_id must belong to the same property as reservation_unit_id'
                        USING ERRCODE = '23503';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER unit_guests_guard_scope BEFORE INSERT OR UPDATE ON unit_guests FOR EACH ROW EXECUTE FUNCTION unit_guests_guard_scope()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS unit_guests_guard_scope ON unit_guests');
        DB::statement('DROP FUNCTION IF EXISTS unit_guests_guard_scope()');
        Schema::dropIfExists('unit_guests');
    }
};
