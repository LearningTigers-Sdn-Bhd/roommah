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
        Schema::create('reservation_cancellation_term_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_cancellation_term_id')->constrained(indexName: 'cancellation_steps_term_fk')->cascadeOnDelete();
            $table->unsignedSmallInteger('days_before');
            $table->decimal('amount', 12, 2)->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['reservation_cancellation_term_id', 'days_before'], 'cancellation_steps_term_days_unique');
            $table->foreign(['reservation_cancellation_term_id', 'property_id'], 'cancellation_steps_term_property_fk')
                ->references(['id', 'property_id'])->on('reservation_cancellation_terms')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE reservation_cancellation_term_steps ADD CONSTRAINT cancellation_steps_days_check CHECK (days_before BETWEEN 0 AND 365)');
        DB::statement('ALTER TABLE reservation_cancellation_term_steps ADD CONSTRAINT cancellation_steps_value_check CHECK ((amount IS NOT NULL AND amount >= 0 AND percent IS NULL) OR (amount IS NULL AND percent IS NOT NULL AND percent BETWEEN 0 AND 100))');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_cancellation_term_steps');
    }
};
