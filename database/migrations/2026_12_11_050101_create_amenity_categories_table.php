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
        Schema::create('amenity_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20);
            $table->string('name', 60);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            // Lets the amenities table require a category of the same type.
            $table->unique(['id', 'type']);
            $table->index(['type', 'position']);
        });

        DB::statement("ALTER TABLE amenity_categories ADD CONSTRAINT amenity_categories_type_check CHECK (type IN ('property', 'room'))");
        DB::statement("ALTER TABLE amenity_categories ADD CONSTRAINT amenity_categories_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement('CREATE UNIQUE INDEX amenity_categories_type_name_unique ON amenity_categories (type, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('amenity_categories');
    }
};
