<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A booking source may name the OTA channel it belongs to. The source and the channel manager rows keep the
     * channel from being deleted while they use it.
     */
    public function up(): void
    {
        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->foreign('ota_channel_id')->references('id')->on('ota_channels')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->dropForeign(['ota_channel_id']);
        });
    }
};
