<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('print_label', 12)->nullable();
            $table->text('description')->nullable();
            $table->string('sell_unit', 10);
            $table->unsignedSmallInteger('max_adults');
            $table->unsignedSmallInteger('max_children')->default(0);
            $table->unsignedSmallInteger('base_occupancy');
            $table->boolean('smoking_allowed')->default(false);
            $table->boolean('pets_allowed')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'archived_at', 'position']);
        });

        DB::statement("ALTER TABLE room_types ADD CONSTRAINT room_types_sell_unit_check CHECK (sell_unit IN ('room', 'bed'))");
        DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_max_adults_check CHECK (max_adults BETWEEN 1 AND 50)');
        DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_max_children_check CHECK (max_children BETWEEN 0 AND 50)');
        DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_base_occupancy_check CHECK (base_occupancy >= 1 AND base_occupancy <= max_adults + max_children)');
        DB::statement("ALTER TABLE room_types ADD CONSTRAINT room_types_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE room_types ADD CONSTRAINT room_types_print_label_check CHECK (print_label IS NULL OR (print_label = upper(print_label) AND print_label = btrim(print_label) AND print_label <> ''))");
        DB::statement('CREATE UNIQUE INDEX room_types_active_name_unique ON room_types (property_id, lower(name)) WHERE archived_at IS NULL');

        // A property created before room types existed must receive the new permissions too.
        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('room_types');
    }
};
