<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommended_item_dismissals', function (Blueprint $table): void {
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('item', 64);
            $table->foreignId('dismissed_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('dismissed_at');
            $table->primary(['property_id', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommended_item_dismissals');
    }
};
