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
        Schema::create('door_passcodes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('door_lock_id');
            $table->foreignId('reservation_unit_id');
            $table->foreign(['door_lock_id', 'property_id'])->references(['id', 'property_id'])->on('door_locks')->restrictOnDelete();
            $table->foreign(['reservation_unit_id', 'property_id'])->references(['id', 'property_id'])->on('reservation_units')->restrictOnDelete();
            $table->string('status', 24);
            $table->text('code')->nullable();
            $table->unsignedBigInteger('provider_passcode_id')->nullable();
            $table->timestamp('checked_in_at');
            $table->timestamp('valid_from');
            $table->timestamp('valid_until');
            $table->string('failure')->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->boolean('retryable')->default(false);
            $table->timestamps();
            $table->index(['property_id', 'reservation_unit_id', 'status']);
            $table->index(['door_lock_id', 'status']);
            $table->index(['status', 'valid_until']);
        });

        DB::statement("ALTER TABLE door_passcodes ADD CHECK (valid_from < valid_until AND status IN ('pending', 'active', 'failed', 'revoking', 'revocation_failed', 'revoked', 'expired'))");
        DB::statement("ALTER TABLE door_passcodes ADD CHECK (status <> 'active' OR (code IS NOT NULL AND provider_passcode_id > 0 AND provider_passcode_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX door_passcodes_current_stay_unique ON door_passcodes (property_id, reservation_unit_id) WHERE status IN ('pending', 'active', 'failed', 'revoking', 'revocation_failed')");
    }

    public function down(): void
    {
        Schema::dropIfExists('door_passcodes');
    }
};
