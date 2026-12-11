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
        Schema::create('property_age_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('label', 50);
            $table->unsignedSmallInteger('min_age');
            $table->unsignedSmallInteger('max_age');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE property_age_groups ADD CONSTRAINT property_age_groups_property_min_age_unique UNIQUE (property_id, min_age) DEFERRABLE INITIALLY DEFERRED');
        DB::statement('CREATE UNIQUE INDEX property_age_groups_property_label_unique ON property_age_groups (property_id, lower(label))');
        DB::statement('ALTER TABLE property_age_groups ADD CONSTRAINT property_age_groups_range_check CHECK (max_age >= min_age AND max_age <= 17)');
        DB::statement("ALTER TABLE property_age_groups ADD CONSTRAINT property_age_groups_label_check CHECK (label = btrim(label) AND label <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_age_groups');
    }
};
