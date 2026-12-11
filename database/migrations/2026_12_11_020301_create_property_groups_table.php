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
        Schema::create('property_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX property_groups_name_lower_unique ON property_groups (lower(name))');
        DB::statement("ALTER TABLE property_groups ADD CONSTRAINT property_groups_name_check CHECK (btrim(name) <> '')");

        Schema::table('properties', function (Blueprint $table): void {
            $table->foreignId('property_group_id')
                ->nullable()
                ->after('code')
                ->constrained('property_groups')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('property_group_id');
        });

        Schema::dropIfExists('property_groups');
    }
};
