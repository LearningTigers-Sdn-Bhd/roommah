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
        Schema::create('user_notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('channel');
            $table->boolean('enabled');
            $table->timestamps();

            $table->unique(['user_id', 'type', 'channel']);
            $table->index('user_id');
        });

        DB::statement("ALTER TABLE user_notification_preferences ADD CONSTRAINT user_notification_preferences_channel_check CHECK (channel IN ('mail', 'database'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_preferences');
    }
};
