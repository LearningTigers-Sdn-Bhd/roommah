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
        Schema::create('reservation_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('builtin_key', 30)->nullable();
            $table->string('name', 80);
            $table->string('icon', 40)->default('list');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_hidden')->default(false);
            $table->string('rule', 30);
            $table->smallInteger('date_offset_days')->nullable();
            $table->unsignedSmallInteger('date_span_days')->nullable();
            $table->boolean('shows_everyone')->default(false);
            $table->string('sort', 40)->default('arrival');
            $table->string('status', 30)->nullable();
            $table->foreignId('booking_source_id')->nullable()->constrained('booking_sources')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('sales_person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('market_segment_id')->nullable()->constrained('market_segments')->nullOnDelete();
            $table->string('remark_kind', 30)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'position']);
        });

        DB::statement('CREATE UNIQUE INDEX reservation_views_property_builtin_unique ON reservation_views (property_id, builtin_key) WHERE builtin_key IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX reservation_views_property_name_unique ON reservation_views (property_id, lower(name))');
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_builtin_key_check CHECK (builtin_key IS NULL OR builtin_key IN ('all', 'arrivals', 'departures', 'in_house', 'diet'))");
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_rule_check CHECK (rule IN ('all', 'arrivals', 'departures', 'in_house'))");
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_status_check CHECK (status IS NULL OR status IN ('confirmed', 'in_house', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_remark_kind_check CHECK (remark_kind IS NULL OR remark_kind IN ('housekeeping', 'dietary', 'package', 'payment'))");
        DB::statement('ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_date_span_days_check CHECK (date_span_days IS NULL OR date_span_days BETWEEN 1 AND 366)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_views');
    }
};
