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
        Schema::create('rate_plan_arrival_weekdays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rate_plan_id')->constrained('rate_plans')->cascadeOnDelete();
            $table->string('weekday', 10);
            $table->timestamps();

            $table->unique(['rate_plan_id', 'weekday']);
        });

        DB::statement("ALTER TABLE rate_plan_arrival_weekdays ADD CONSTRAINT rate_plan_arrival_weekdays_check CHECK (weekday IN ('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_plan_arrival_weekdays');
    }
};
