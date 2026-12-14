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
        Schema::create('facility_boats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->smallInteger('seats')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'property_id']);
        });

        DB::statement('CREATE UNIQUE INDEX facility_boats_property_name_unique ON facility_boats (property_id, lower(name)) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE facility_boats ADD CONSTRAINT facility_boats_seats_check CHECK (seats > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_boats');
    }
};
