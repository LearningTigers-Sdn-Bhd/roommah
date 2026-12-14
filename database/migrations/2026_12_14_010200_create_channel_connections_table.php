<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One OTA connected to a channel property. `settings` is the adapter payload sent to Channex (hotel id and options)
     * and never holds an OTA password. `unmapped_rate_plan_id` is the plan a booking on an OTA rate that is not mapped
     * at Channex is saved on; null refuses such bookings.
     */
    public function up(): void
    {
        Schema::create('channel_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ota_channel_id')->constrained()->restrictOnDelete();
            $table->string('external_channel_id', 40)->nullable()->unique();
            $table->jsonb('settings');
            $table->foreignId('unmapped_rate_plan_id')->nullable()->constrained('rate_plans')->nullOnDelete();
            $table->string('status', 20);
            $table->timestamp('activated_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['channel_property_id', 'ota_channel_id']);
        });

        DB::statement("ALTER TABLE channel_connections ADD CONSTRAINT channel_connections_status_check CHECK (status IN ('draft', 'mapped', 'active', 'paused', 'error'))");
        DB::statement("ALTER TABLE channel_connections ADD CONSTRAINT channel_connections_settings_object_check CHECK (jsonb_typeof(settings) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_connections');
    }
};
