<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per property that sells through the channel manager: the Channex property and its sync state.
     */
    public function up(): void
    {
        Schema::create('channel_properties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->restrictOnDelete();
            $table->string('provider', 20);
            $table->string('external_property_id', 40)->unique();
            $table->string('status', 20);
            $table->timestamp('paused_until')->nullable();
            $table->timestamp('structure_synced_at')->nullable();
            $table->timestamp('changes_sent_at')->nullable();
            $table->timestamp('full_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'paused_until']);
        });

        DB::statement("ALTER TABLE channel_properties ADD CONSTRAINT channel_properties_provider_check CHECK (provider IN ('channex'))");
        DB::statement("ALTER TABLE channel_properties ADD CONSTRAINT channel_properties_status_check CHECK (status IN ('not_synced', 'synced', 'paused', 'error'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_properties');
    }
};
