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
        Schema::create('report_layouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->string('report_key', 64);
            $table->string('orientation', 16);
            $table->timestamps();

            $table->unique(['property_id', 'report_key']);
        });

        DB::statement("ALTER TABLE report_layouts ADD CONSTRAINT report_layouts_orientation_check CHECK (orientation IN ('portrait', 'landscape'))");

        Schema::create('report_layout_columns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_layout_id')->constrained('report_layouts')->cascadeOnDelete();
            $table->string('column_key', 64);
            $table->unsignedSmallInteger('position');
            $table->boolean('is_visible');
            $table->string('align', 16)->nullable();

            $table->unique(['report_layout_id', 'column_key']);
            $table->unique(['report_layout_id', 'position']);
        });

        DB::statement("ALTER TABLE report_layout_columns ADD CONSTRAINT report_layout_columns_align_check CHECK (align IS NULL OR align IN ('left', 'center', 'right'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('report_layout_columns');
        Schema::dropIfExists('report_layouts');
    }
};
