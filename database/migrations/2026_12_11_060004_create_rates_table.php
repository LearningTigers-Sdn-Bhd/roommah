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
        Schema::create('rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('rate_plan_id')->constrained('rate_plans')->restrictOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2)->nullable();
            $table->unsignedSmallInteger('min_stay')->nullable();
            $table->unsignedSmallInteger('max_stay')->nullable();
            $table->boolean('closed_to_arrival')->default(false);
            $table->boolean('closed_to_departure')->default(false);
            $table->boolean('stop_sell')->default(false);
            $table->timestamps();

            $table->unique(['property_id', 'rate_plan_id', 'room_type_id', 'date'], 'rates_property_plan_room_date_unique');
            $table->index(['property_id', 'rate_plan_id', 'date']);
            $table->index('room_type_id');
        });

        DB::statement('ALTER TABLE rates ADD CONSTRAINT rates_amount_check CHECK (amount IS NULL OR amount >= 0)');
        DB::statement('ALTER TABLE rates ADD CONSTRAINT rates_stay_check CHECK ((min_stay IS NULL OR min_stay >= 1) AND (max_stay IS NULL OR max_stay >= 1) AND (min_stay IS NULL OR max_stay IS NULL OR max_stay >= min_stay))');
    }

    public function down(): void
    {
        Schema::dropIfExists('rates');
    }
};
