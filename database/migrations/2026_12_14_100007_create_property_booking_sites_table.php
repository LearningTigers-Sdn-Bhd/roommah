<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The booking website of a property: its mode, payment mode, template and saved design.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_booking_sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mode', 20);
            $table->string('payment_mode', 10)->default('test');
            $table->foreignId('site_template_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('main_color', 7)->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE property_booking_sites ADD CONSTRAINT property_booking_sites_mode_check CHECK (mode IN ('microsite', 'api-only'))");
        DB::statement("ALTER TABLE property_booking_sites ADD CONSTRAINT property_booking_sites_payment_mode_check CHECK (payment_mode IN ('test', 'live'))");
        DB::statement("ALTER TABLE property_booking_sites ADD CONSTRAINT property_booking_sites_color_check CHECK (main_color IS NULL OR main_color ~ '^#[0-9A-Fa-f]{6}$')");

        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('property_booking_sites');
    }
};
