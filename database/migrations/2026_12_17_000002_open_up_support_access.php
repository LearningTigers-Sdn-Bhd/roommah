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
        // Retain the historical expiry and identity check. PostgreSQL allows a null expiry for new sessions.
        DB::statement('ALTER TABLE support_access_sessions ALTER COLUMN expires_at DROP NOT NULL');
        Schema::table('property_settings', fn (Blueprint $table) => $table->boolean('allow_support_money_corrections')->default(true));
    }

    public function down(): void
    {
        Schema::table('property_settings', fn (Blueprint $table) => $table->dropColumn('allow_support_money_corrections'));
        DB::statement("UPDATE support_access_sessions SET expires_at = started_at + INTERVAL '30 minutes' WHERE expires_at IS NULL");
        DB::statement('ALTER TABLE support_access_sessions ALTER COLUMN expires_at SET NOT NULL');
    }
};
