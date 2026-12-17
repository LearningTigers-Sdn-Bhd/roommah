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
        DB::statement('ALTER TABLE support_access_sessions DROP CONSTRAINT support_access_sessions_identity_check');
        Schema::table('support_access_sessions', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        DB::statement('ALTER TABLE support_access_sessions ADD CONSTRAINT support_access_sessions_identity_check CHECK (actor_id <> staff_user_id)');
        Schema::table('property_settings', fn (Blueprint $table) => $table->boolean('allow_support_money_corrections')->default(true));
    }

    public function down(): void
    {
        Schema::table('property_settings', fn (Blueprint $table) => $table->dropColumn('allow_support_money_corrections'));
        Schema::table('support_access_sessions', fn (Blueprint $table) => $table->timestampTz('expires_at')->nullable());
    }
};
