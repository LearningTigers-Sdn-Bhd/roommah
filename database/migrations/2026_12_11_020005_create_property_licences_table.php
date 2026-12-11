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
        Schema::create('property_licences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('issuer', 150);
            $table->string('number', 50);
            $table->date('expires_on')->nullable();
            $table->boolean('show_on_documents')->default(false);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->index(['property_id', 'position']);
        });

        DB::statement("ALTER TABLE property_licences ADD CONSTRAINT property_licences_text_check CHECK (btrim(issuer) <> '' AND btrim(number) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_licences');
    }
};
