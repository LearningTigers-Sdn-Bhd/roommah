<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX ai_connections_one_active');
    }

    public function down(): void
    {
        // Refuse rollback if a property still has multiple connections. Never delete its tokens.
        DB::statement('CREATE UNIQUE INDEX ai_connections_one_active ON ai_connections (property_id) WHERE revoked_at IS NULL');
    }
};
