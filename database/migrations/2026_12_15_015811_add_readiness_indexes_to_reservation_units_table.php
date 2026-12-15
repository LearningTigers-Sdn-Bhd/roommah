<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX reservation_units_due_arrivals ON reservation_units (property_id, arrival_date) WHERE status = 'confirmed' AND late_arrival_expected = false");
        DB::statement("CREATE INDEX reservation_units_due_departures ON reservation_units (property_id, departure_date) WHERE status = 'checked_in'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX reservation_units_due_arrivals');
        DB::statement('DROP INDEX reservation_units_due_departures');
    }
};
