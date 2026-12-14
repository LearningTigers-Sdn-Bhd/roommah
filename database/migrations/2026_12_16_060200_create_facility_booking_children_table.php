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
        Schema::create('facility_booking_children', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('facility_booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('age');
            $table->timestamps();

            $table->index('facility_booking_id');
        });

        DB::statement('ALTER TABLE facility_booking_children ADD CONSTRAINT facility_booking_children_age_check CHECK (age BETWEEN 0 AND 17)');
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_booking_children');
    }
};
