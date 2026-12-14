<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a property tells guests on its booking website: frequently asked questions, extra topics and how to get there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_faqs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 100)->nullable();
            $table->string('question', 200);
            $table->string('answer', 1000);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['property_id', 'position']);
        });

        Schema::create('property_info_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->string('body', 2000);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['property_id', 'position']);
        });

        Schema::create('property_transport_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('directions')->nullable();
            $table->unsignedSmallInteger('airport_distance_km')->nullable();
            $table->unsignedSmallInteger('airport_travel_minutes')->nullable();
            $table->unsignedSmallInteger('station_distance_km')->nullable();
            $table->unsignedSmallInteger('station_travel_minutes')->nullable();
            $table->unsignedSmallInteger('city_centre_distance_km')->nullable();
            $table->unsignedSmallInteger('city_centre_travel_minutes')->nullable();
            $table->string('nearest_transit_stop', 200)->nullable();
            $table->boolean('airport_transfer_offered')->default(false);
            $table->decimal('airport_transfer_price', 12, 2)->nullable();
            $table->unsignedSmallInteger('airport_transfer_lead_hours')->nullable();
            $table->string('pickup_point', 200)->nullable();
            $table->string('shuttle_schedule', 200)->nullable();
            $table->string('parking_notes', 500)->nullable();
            $table->string('transport_notes', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_transport_details');
        Schema::dropIfExists('property_info_topics');
        Schema::dropIfExists('property_faqs');
    }
};
