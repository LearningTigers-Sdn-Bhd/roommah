<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A problem the provider reported or Roommah found, such as a booking that could not be saved or a rate error. The
     * same event for the same revision is kept once while it is open.
     */
    public function up(): void
    {
        Schema::create('channel_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('external_booking_id', 40)->nullable();
            $table->string('revision_id', 40)->nullable();
            $table->jsonb('payload');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['channel_property_id', 'resolved_at']);
            $table->index(['channel_property_id', 'event', 'revision_id']);
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX channel_alerts_open_revision_unique
                ON channel_alerts (channel_property_id, event, revision_id)
                WHERE resolved_at IS NULL AND revision_id IS NOT NULL
            SQL);
        DB::statement("ALTER TABLE channel_alerts ADD CONSTRAINT channel_alerts_event_check CHECK (event IN ('non_acked_booking', 'booking_unmapped_room', 'booking_unmapped_rate', 'sync_error', 'rate_error', 'structure_sync_failed', 'removal_blocked', 'ota_payment_not_posted', 'booking_not_saved'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_alerts');
    }
};
