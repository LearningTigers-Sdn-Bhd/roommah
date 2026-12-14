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
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_unit_owner')->default(false);
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_unit_owner_not_admin_check CHECK (NOT (is_admin AND is_unit_owner))');

        // One row is one invitation and its outcome. A new email has no user until the owner activates the account.
        Schema::create('unit_owner_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('unit_owner_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->string('status', 10)->default('pending');
            $table->char('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('unit_owner_id');
            $table->index('invited_by');
        });

        DB::statement('ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_owner_foreign FOREIGN KEY (unit_owner_id, property_id) REFERENCES unit_owners (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_status_check CHECK (status IN ('pending', 'active', 'revoked'))");
        DB::statement('ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_email_lower_check CHECK (email = lower(email))');
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_active_check CHECK (status <> 'active' OR (accepted_at IS NOT NULL AND user_id IS NOT NULL))");
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_revoked_check CHECK (status <> 'revoked' OR revoked_at IS NOT NULL)");
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_pending_check CHECK (status <> 'pending' OR user_id IS NOT NULL OR (token_hash IS NOT NULL AND expires_at IS NOT NULL))");
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_token_pending_check CHECK (token_hash IS NULL OR status = 'pending')");
        DB::statement("CREATE UNIQUE INDEX unit_owner_users_open_owner_unique ON unit_owner_users (unit_owner_id) WHERE status <> 'revoked'");
        DB::statement("CREATE UNIQUE INDEX unit_owner_users_open_user_unique ON unit_owner_users (property_id, user_id) WHERE status <> 'revoked' AND user_id IS NOT NULL");
        DB::statement("CREATE UNIQUE INDEX unit_owner_users_open_email_unique ON unit_owner_users (property_id, email) WHERE status <> 'revoked'");
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_owner_users');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_unit_owner_not_admin_check');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_unit_owner');
        });
    }
};
