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
        Schema::create('transport_crew', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 60);
            $table->string('phone', 30)->nullable();
            // A subcontractor's name. Null means own staff.
            $table->string('works_for', 60)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'property_id'], 'transport_crew_id_property_id_unique');
            $table->index(['property_id', 'active']);
        });

        DB::statement('CREATE UNIQUE INDEX transport_crew_property_name_unique ON transport_crew (property_id, lower(name)) WHERE deleted_at IS NULL');
        DB::statement("ALTER TABLE transport_crew ADD CONSTRAINT transport_crew_name_check CHECK (name = btrim(name) AND name <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_crew');
    }
};
