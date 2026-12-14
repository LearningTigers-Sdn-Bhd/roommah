<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_turns', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('ai_thread_id')->constrained()->cascadeOnDelete();
            $table->text('guest_text')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('created_at');
            $table->index(['property_id', 'ai_thread_id', 'id']);
            $table->index('ai_thread_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_turns');
    }
};
