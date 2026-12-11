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
        Schema::create('staff_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('email');
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_sent_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['property_id', 'accepted_at', 'revoked_at']);
        });

        DB::statement('CREATE UNIQUE INDEX staff_invitations_open_unique ON staff_invitations (property_id, email) WHERE accepted_at IS NULL AND revoked_at IS NULL');
        DB::statement('ALTER TABLE staff_invitations ADD CONSTRAINT staff_invitations_email_lower_check CHECK (email = lower(email))');
        DB::statement('ALTER TABLE staff_invitations ADD CONSTRAINT staff_invitations_single_resolution_check CHECK (NOT (accepted_at IS NOT NULL AND revoked_at IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
    }
};
