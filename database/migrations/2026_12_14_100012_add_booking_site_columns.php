<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A property's public web address and map pin, and whether a rate plan is sold on the booking website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->string('slug', 50)->nullable()->unique();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('google_maps_url', 2048)->nullable();
        });

        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_slug_check CHECK (slug IS NULL OR slug ~ '^[a-z0-9-]{3,50}$')");

        Schema::table('rate_plans', function (Blueprint $table): void {
            $table->boolean('bookable_online')->default(false);
        });

        DB::statement('CREATE INDEX rate_plans_bookable_online_index ON rate_plans (property_id) WHERE bookable_online');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS rate_plans_bookable_online_index');

        Schema::table('rate_plans', function (Blueprint $table): void {
            $table->dropColumn('bookable_online');
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn(['slug', 'latitude', 'longitude', 'google_maps_url']);
        });
    }
};
