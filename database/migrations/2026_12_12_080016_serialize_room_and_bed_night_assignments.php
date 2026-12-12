<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION unit_nights_lock_assignment_room() RETURNS trigger AS $$
            BEGIN
                PERFORM id FROM rooms
                WHERE id = COALESCE(NEW.room_id, (SELECT room_id FROM beds WHERE id = NEW.bed_id))
                FOR NO KEY UPDATE;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            -- PostgreSQL fires triggers of the same kind in name order. Lock before checking conflicts.
            CREATE TRIGGER unit_nights_assignment_lock BEFORE INSERT OR UPDATE ON unit_nights
            FOR EACH ROW EXECUTE FUNCTION unit_nights_lock_assignment_room();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER unit_nights_assignment_lock ON unit_nights;
            DROP FUNCTION unit_nights_lock_assignment_room();
            SQL);
    }
};
