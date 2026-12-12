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
        Schema::create('market_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->string('name', 50);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'property_id'], 'market_segments_id_property_id_unique');
        });

        DB::statement('CREATE UNIQUE INDEX market_segments_property_name_unique ON market_segments (property_id, lower(name)) WHERE deleted_at IS NULL');
        DB::statement("ALTER TABLE market_segments ADD CONSTRAINT market_segments_name_check CHECK (btrim(name) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('market_segments');
    }
};
