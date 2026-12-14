<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One booking revision as Channex sent it. `revision_id` is unique, so a duplicate is ignored. `inserted_at` is the
     * provider's own time for the revision: a revision older than one already applied for the same booking changes
     * nothing. `processed_at` means the reservation is saved; `acknowledged_at` means Channex took the acknowledgement.
     */
    public function up(): void
    {
        Schema::create('channel_booking_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_property_id')->constrained()->restrictOnDelete();
            $table->foreignId('channel_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_booking_id', 40);
            $table->string('revision_id', 40)->unique();
            $table->string('kind', 20);
            $table->timestamp('inserted_at')->nullable();
            $table->jsonb('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->boolean('superseded')->default(false);
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['channel_property_id', 'external_booking_id']);
            $table->index(['channel_property_id', 'processed_at']);
        });

        DB::statement("ALTER TABLE channel_booking_revisions ADD CONSTRAINT channel_booking_revisions_kind_check CHECK (kind IN ('new', 'modified', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_booking_revisions');
    }
};
