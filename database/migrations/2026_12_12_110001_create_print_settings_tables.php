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
        Schema::create('print_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->restrictOnDelete();
            $table->string('font')->default('office');
            $table->string('font_size')->default('medium');
            $table->string('table_style')->default('lined');
            $table->boolean('show_logo')->default(true);
            $table->boolean('show_address')->default(true);
            $table->boolean('show_contact')->default(true);
            $table->boolean('show_registration_number')->default(true);
            $table->boolean('show_tin')->default(false);
            $table->string('footer_text', 500)->nullable();
            $table->boolean('show_unit_on_lines')->default(false);
            $table->boolean('nightly_breakdown')->default(true);
            $table->boolean('tax_breakdown')->default(true);
            $table->boolean('show_amount_in_words')->default(false);
            $table->boolean('show_signature_lines')->default(false);
            $table->string('bank_details', 500)->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE print_settings ADD CONSTRAINT print_settings_font_check CHECK (font IN ('office', 'modern', 'fancy', 'handwritten'))");
        DB::statement("ALTER TABLE print_settings ADD CONSTRAINT print_settings_font_size_check CHECK (font_size IN ('small', 'medium', 'large'))");
        DB::statement("ALTER TABLE print_settings ADD CONSTRAINT print_settings_table_style_check CHECK (table_style IN ('minimal', 'lined', 'shaded'))");
        DB::statement("ALTER TABLE print_settings ADD CONSTRAINT print_settings_footer_text_check CHECK (footer_text IS NULL OR (footer_text = btrim(footer_text) AND footer_text <> ''))");
        DB::statement("ALTER TABLE print_settings ADD CONSTRAINT print_settings_bank_details_check CHECK (bank_details IS NULL OR (bank_details = btrim(bank_details) AND bank_details <> ''))");

        Schema::create('print_setting_taxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('print_setting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_id')->constrained()->restrictOnDelete();

            $table->unique(['print_setting_id', 'tax_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_setting_taxes');
        Schema::dropIfExists('print_settings');
    }
};
