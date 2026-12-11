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
        Schema::table('properties', function (Blueprint $table): void {
            $table->string('document_prefix', 10)->nullable()->unique()->after('property_group_id');
        });

        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_document_prefix_check CHECK (document_prefix IS NULL OR document_prefix ~ '^[A-Z0-9]{3,10}$')");

        Schema::create('property_document_prefix_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('prefix', 10)->unique();
            $table->timestamps();

            $table->index('property_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_document_prefix_histories');

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn('document_prefix');
        });
    }
};
