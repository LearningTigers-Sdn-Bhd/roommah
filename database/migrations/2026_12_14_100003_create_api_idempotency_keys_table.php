<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The first answer to one `Idempotency-Key` on one path. The fingerprint of the request body makes a repeat with another
 * body answer 409 instead of replaying the first answer. See SEC-06.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('path');
            $table->string('method', 10);
            $table->string('fingerprint', 64);
            $table->unsignedSmallInteger('status');
            $table->text('body');
            $table->timestamps();

            $table->unique(['booking_client_id', 'key', 'path', 'method']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
