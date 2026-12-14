<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_ai_scopes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 32);
            $table->boolean('allowed')->default(false);
            $table->boolean('enabled')->default(false);
            $table->timestamps();
            $table->unique(['property_id', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_ai_scopes');
    }
};
