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
        Schema::create('meal_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('meal_type', 20)->default('other');
            $table->time('starts_at', 0);
            $table->time('ends_at', 0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'meal_periods_id_property_id_unique');
            $table->index(['property_id', 'active', 'starts_at']);
        });

        DB::statement('CREATE UNIQUE INDEX meal_periods_property_name_unique ON meal_periods (property_id, lower(name))');
        DB::statement('ALTER TABLE meal_periods ADD CONSTRAINT meal_periods_time_order_check CHECK (ends_at > starts_at)');
        DB::statement("ALTER TABLE meal_periods ADD CONSTRAINT meal_periods_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE meal_periods ADD CONSTRAINT meal_periods_meal_type_check CHECK (meal_type IN ('breakfast', 'lunch', 'dinner', 'other'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_periods');
    }
};
