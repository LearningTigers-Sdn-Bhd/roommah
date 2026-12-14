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
        Schema::create('door_locks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreign('property_id', 'door_locks_connection_property_foreign')->references('property_id')->on('door_lock_connections')->restrictOnDelete();
            $table->foreignId('room_id')->nullable();
            $table->foreign(['room_id', 'property_id'])->references(['id', 'property_id'])->on('rooms')->restrictOnDelete();
            $table->unsignedBigInteger('provider_lock_id')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('battery_percent')->nullable();
            $table->boolean('has_gateway');
            $table->boolean('available')->default(true);
            $table->timestamps();
            $table->unique(['property_id', 'room_id']);
            $table->unique(['id', 'property_id']);
        });

        DB::statement('ALTER TABLE door_locks ADD CHECK (provider_lock_id > 0 AND battery_percent BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('door_locks');
    }
};
