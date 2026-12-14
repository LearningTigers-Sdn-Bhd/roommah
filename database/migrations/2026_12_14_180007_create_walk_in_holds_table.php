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
        Schema::table('booking_holds', static function (Blueprint $table): void {
            $table->unsignedBigInteger('booking_client_id')->nullable()->change();
            $table->unique(['id', 'property_id']);
        });
        Schema::create('walk_in_holds', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_hold_id')->unique();
            $table->foreign(['booking_hold_id', 'property_id'])->references(['id', 'property_id'])->on('booking_holds')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('booking_holds')->whereNull('booking_client_id')->exists()) {
            throw new RuntimeException('Cannot remove walk-in booking history. Apply a forward fix instead.');
        }
        Schema::dropIfExists('walk_in_holds');
        Schema::table('booking_holds', static function (Blueprint $table): void {
            $table->dropUnique(['id', 'property_id']);
            $table->unsignedBigInteger('booking_client_id')->nullable(false)->change();
        });
    }
};
