<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_pre_check_in_tokens', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_unit_id');
            $table->foreign(['reservation_unit_id', 'property_id'], 'pre_check_in_tokens_stay_foreign')
                ->references(['id', 'property_id'])->on('reservation_units')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['property_id', 'reservation_unit_id', 'revoked_at'], 'pre_check_in_tokens_stay_revocation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_pre_check_in_tokens');
    }
};
