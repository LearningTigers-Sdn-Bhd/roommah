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
        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->text('url');
            $table->text('secret');
            $table->boolean('is_active')->default(true);
            $table->timestamp('failing_since')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 200)->nullable();
            $table->timestamps();
            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'is_active']);
        });

        DB::statement("ALTER TABLE webhook_endpoints ADD CHECK (url LIKE 'https://%')");
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_endpoints');
    }
};
