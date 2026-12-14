<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_wifi_networks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('ssid', 32);
            $table->text('password')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['property_id', 'ssid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_wifi_networks');
    }
};
