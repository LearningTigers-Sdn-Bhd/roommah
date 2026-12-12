<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string ICONS = "'phone','message-circle','mail','globe','users','handshake','briefcase-business','building-2','footprints','ticket','megaphone','star'";

    private const string COLORS = "'gray','red','orange','amber','green','teal','blue','indigo','violet','pink'";

    public function up(): void
    {
        Schema::create('booking_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('type', 20);
            $table->unsignedBigInteger('ota_channel_id')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order');
            $table->string('badge_icon', 30)->nullable();
            $table->string('badge_letters', 2)->nullable();
            $table->string('badge_color', 20);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['id', 'property_id'], 'booking_sources_id_property_id_unique');
            $table->index(['property_id', 'sort_order']);
        });

        DB::statement('CREATE UNIQUE INDEX booking_sources_property_name_unique ON booking_sources (property_id, lower(name)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX booking_sources_one_system_per_type ON booking_sources (property_id, type) WHERE is_system');
        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_type_check CHECK (type IN ('direct', 'ota', 'company', 'walk_in', 'booking_engine'))");
        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_ota_channel_check CHECK ((type = 'ota') = (ota_channel_id IS NOT NULL))");
        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_system_type_check CHECK (type NOT IN ('company', 'walk_in', 'booking_engine') OR is_system)");
        DB::statement('ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_badge_check CHECK ((badge_icon IS NULL) <> (badge_letters IS NULL))');
        DB::statement('ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_badge_icon_check CHECK (badge_icon IS NULL OR badge_icon IN ('.self::ICONS.'))');
        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_badge_letters_check CHECK (badge_letters IS NULL OR badge_letters ~ '^[A-Z0-9]{1,2}$')");
        DB::statement('ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_badge_color_check CHECK (badge_color IN ('.self::COLORS.'))');
        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_name_check CHECK (btrim(name) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_sources');
    }
};
