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
        Schema::create('amenities', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('type', 20);
            $table->unsignedBigInteger('amenity_category_id');
            $table->string('icon', 100)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('amenity_category_id');
            $table->index(['type', 'active', 'position']);
        });

        DB::statement("ALTER TABLE amenities ADD CONSTRAINT amenities_type_check CHECK (type IN ('property', 'room'))");
        DB::statement("ALTER TABLE amenities ADD CONSTRAINT amenities_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE amenities ADD CONSTRAINT amenities_icon_check CHECK (icon IS NULL OR (icon = btrim(icon) AND icon <> ''))");
        DB::statement('CREATE UNIQUE INDEX amenities_type_name_unique ON amenities (type, lower(name))');
        DB::statement(
            'ALTER TABLE amenities ADD CONSTRAINT amenities_category_type_foreign '
            .'FOREIGN KEY (amenity_category_id, type) REFERENCES amenity_categories (id, type) ON DELETE RESTRICT',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('amenities');
    }
};
