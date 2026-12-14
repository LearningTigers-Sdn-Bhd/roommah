<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A facility booking belongs to a reservation or to an event, and bills to a folio of that same owner. */
    public function up(): void
    {
        Schema::table('facility_bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('reservation_id')->nullable()->change();
            $table->unsignedBigInteger('event_id')->nullable()->after('reservation_id');
            $table->index(['event_id', 'property_id']);
        });

        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_event_foreign FOREIGN KEY (event_id, property_id) REFERENCES events (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_folio_event_foreign FOREIGN KEY (folio_id, event_id) REFERENCES folios (id, event_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_owner_check CHECK ((reservation_id IS NULL) <> (event_id IS NULL))');
        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_event_unit_check CHECK (event_id IS NULL OR reservation_unit_id IS NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT facility_bookings_event_unit_check');
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT facility_bookings_owner_check');
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT facility_bookings_folio_event_foreign');
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT facility_bookings_event_foreign');
        Schema::table('facility_bookings', function (Blueprint $table): void {
            $table->dropIndex(['event_id', 'property_id']);
            $table->dropColumn('event_id');
            $table->unsignedBigInteger('reservation_id')->nullable(false)->change();
        });
    }
};
