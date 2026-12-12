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
        Schema::create('rate_occupancy_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rate_id')->constrained('rates')->cascadeOnDelete();
            $table->unsignedSmallInteger('adults');
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['rate_id', 'adults']);
        });

        DB::statement('ALTER TABLE rate_occupancy_prices ADD CONSTRAINT rate_occupancy_prices_check CHECK (adults >= 1 AND amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_occupancy_prices');
    }
};
