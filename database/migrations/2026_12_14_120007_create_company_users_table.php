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
            $table->boolean('is_company_user')->default(false)->after('is_admin')->index();
        });

        Schema::create('company_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20);
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index(['company_id', 'status']);
        });

        DB::statement('ALTER TABLE company_users ADD CONSTRAINT company_users_company_foreign FOREIGN KEY (company_id, property_id) REFERENCES companies (id, property_id) ON DELETE CASCADE');
        DB::statement("ALTER TABLE company_users ADD CONSTRAINT company_users_status_check CHECK (status IN ('pending', 'active', 'revoked'))");
        DB::statement('ALTER TABLE company_users ADD CONSTRAINT company_users_active_accepted_check CHECK (status <> \'active\' OR accepted_at IS NOT NULL)');
        DB::statement('ALTER TABLE company_users ADD CONSTRAINT company_users_revoked_check CHECK (status <> \'revoked\' OR revoked_at IS NOT NULL)');
        DB::statement('ALTER TABLE company_users ADD CONSTRAINT company_users_pending_token_check CHECK (status <> \'pending\' OR (token_hash IS NOT NULL AND expires_at IS NOT NULL))');

        DB::statement("CREATE UNIQUE INDEX company_users_open_company_unique ON company_users (company_id) WHERE status IN ('pending', 'active')");
        DB::statement("CREATE UNIQUE INDEX company_users_open_user_unique ON company_users (property_id, user_id) WHERE status IN ('pending', 'active')");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_users');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_company_user']);
            $table->dropColumn('is_company_user');
        });
    }
};
