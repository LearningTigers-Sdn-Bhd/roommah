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
        Schema::create('reservation_unit_children', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_unit_id')->constrained('reservation_units')->cascadeOnDelete();
            $table->unsignedSmallInteger('age');

            $table->index('reservation_unit_id');
        });

        DB::statement('ALTER TABLE reservation_unit_children ADD CONSTRAINT reservation_unit_children_age_check CHECK (age >= 0 AND age <= 17)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_unit_children');
    }
};
