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
        Schema::create('partner_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->unique()->constrained()->restrictOnDelete();
            $table->string('email');
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('invited_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX partner_invitations_open_email_idx ON partner_invitations (email) WHERE closed_at IS NULL');
        DB::statement('ALTER TABLE partner_invitations ADD CONSTRAINT partner_invitations_lowercase_email CHECK (email = lower(email))');
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_invitations');
    }
};
