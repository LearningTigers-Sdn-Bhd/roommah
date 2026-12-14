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
        Schema::create('facility_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_id');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();

            $table->unique(['facility_id', 'starts_at', 'ends_at']);
            $table->foreign(['facility_id', 'property_id'])->references(['id', 'property_id'])->on('facilities')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE facility_sessions ADD CONSTRAINT facility_sessions_times_check CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_sessions');
    }
};
