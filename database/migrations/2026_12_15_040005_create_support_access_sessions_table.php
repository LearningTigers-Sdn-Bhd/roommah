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
        Schema::create('support_access_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('staff_user_id')->index()->constrained('users')->restrictOnDelete();
            $table->string('reason');
            $table->timestampTz('started_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('ended_at')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX support_access_sessions_open_actor_idx ON support_access_sessions (actor_id) WHERE ended_at IS NULL');
        DB::statement("ALTER TABLE support_access_sessions ADD CONSTRAINT support_access_sessions_reason_check CHECK (reason IN ('onboarding', 'support', 'setup_check'))");
        DB::statement('ALTER TABLE support_access_sessions ADD CONSTRAINT support_access_sessions_identity_check CHECK (actor_id <> staff_user_id AND expires_at > started_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_sessions');
    }
};
