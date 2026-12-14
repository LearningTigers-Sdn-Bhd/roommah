<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shared microsite templates an admin releases, and the custom ones assigned to one property.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('type', 20);
            $table->foreignId('property_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->boolean('allows_main_color')->default(false);
            $table->string('preview_url')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE site_templates ADD CONSTRAINT site_templates_type_check CHECK (type IN ('standard', 'custom'))");
        DB::statement("ALTER TABLE site_templates ADD CONSTRAINT site_templates_type_property_check CHECK ((type = 'custom' AND property_id IS NOT NULL) OR (type = 'standard' AND property_id IS NULL))");
        DB::statement("ALTER TABLE site_templates ADD CONSTRAINT site_templates_status_check CHECK (status IN ('draft', 'available', 'retired'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('site_templates');
    }
};
