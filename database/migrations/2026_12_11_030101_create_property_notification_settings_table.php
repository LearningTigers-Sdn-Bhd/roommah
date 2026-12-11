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
        Schema::create('property_notification_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('channel');
            $table->boolean('enabled');
            $table->timestamps();

            $table->unique(['property_id', 'type', 'channel']);
            $table->index('property_id');
        });

        DB::statement("ALTER TABLE property_notification_settings ADD CONSTRAINT property_notification_settings_channel_check CHECK (channel IN ('mail', 'database'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_notification_settings');
    }
};
