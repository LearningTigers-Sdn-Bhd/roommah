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
        Schema::create('property_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained('properties')->restrictOnDelete();
            $table->char('currency', 3)->default('MYR');
            $table->string('time_zone')->default('Asia/Kuala_Lumpur');
            $table->string('default_locale')->default('en');
            $table->time('check_in_time')->default('15:00');
            $table->time('check_out_time')->default('11:00');
            $table->unsignedInteger('arrival_grace_minutes')->default(0);
            $table->boolean('auto_assign_rooms')->default(true);
            $table->string('weekend_nights')->default('fri_sat');
            $table->boolean('allow_support_access')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_default_locale_check CHECK (default_locale IN ('en', 'ms'))");
        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_weekend_nights_check CHECK (weekend_nights IN ('fri_sat', 'sat_sun'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_settings');
    }
};
