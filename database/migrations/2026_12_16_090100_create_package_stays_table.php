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
        Schema::create('rate_plan_package_legs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->foreign(['rate_plan_id', 'property_id'])->references(['id', 'property_id'])->on('rate_plans')->cascadeOnDelete();
            $table->smallInteger('leg_order');
            $table->foreignId('leg_property_id')->nullable()->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('partner_rate_plan_id')->nullable();
            $table->foreign(['partner_rate_plan_id', 'leg_property_id'], 'package_partner_plan_fk')->references(['id', 'property_id'])->on('rate_plans')->restrictOnDelete();
            $table->smallInteger('default_nights');
            $table->string('third_party_name')->nullable();
            $table->unique(['rate_plan_id', 'leg_order']);
            $table->unique(['rate_plan_id', 'leg_property_id']);
        });
        DB::statement('ALTER TABLE rate_plan_package_legs ADD CHECK (default_nights BETWEEN 1 AND 30 AND (leg_property_id IS NULL) = (third_party_name IS NOT NULL) AND (partner_rate_plan_id IS NOT NULL) = (leg_property_id IS NOT NULL AND leg_property_id <> property_id))');
        Schema::create('package_stays', function (Blueprint $table): void {
            $table->id();
            $table->uuid('package_group_id')->index();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id')->unique();
            $table->foreign(['reservation_id', 'property_id'])->references(['id', 'property_id'])->on('reservations')->restrictOnDelete();
            $table->smallInteger('leg_order');
            $table->unsignedBigInteger('selling_property_id');
            $table->unsignedBigInteger('selling_reservation_id');
            $table->foreign(['selling_reservation_id', 'selling_property_id'], 'package_seller_fk')->references(['id', 'property_id'])->on('reservations')->restrictOnDelete();
            $table->unique(['selling_reservation_id', 'leg_order']);
        });
        Schema::create('package_external_legs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('selling_reservation_id');
            $table->foreign(['selling_reservation_id', 'property_id'], 'package_external_seller_fk')->references(['id', 'property_id'])->on('reservations')->restrictOnDelete();
            $table->smallInteger('leg_order');
            $table->string('hotel_name');
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->string('confirmation_number')->nullable();
            $table->text('notes')->nullable();
            $table->unique(['selling_reservation_id', 'leg_order']);
        });
        DB::statement('ALTER TABLE package_external_legs ADD CHECK (departure_date > arrival_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('package_external_legs');
        Schema::dropIfExists('package_stays');
        Schema::dropIfExists('rate_plan_package_legs');
    }
};
