<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'einvoice.validated', 'einvoice.rejected', 'einvoice.cancelled', 'webhook.test', 'night_audit.completed'");
    }

    public function down(): void
    {
        DB::table('webhook_endpoint_events')->where('event', 'night_audit.completed')->delete();
        $this->allow("'einvoice.validated', 'einvoice.rejected', 'einvoice.cancelled', 'webhook.test'");
    }

    private function allow(string $events): void
    {
        DB::statement('ALTER TABLE webhook_endpoint_events DROP CONSTRAINT webhook_endpoint_events_event_check');
        DB::statement("ALTER TABLE webhook_endpoint_events ADD CONSTRAINT webhook_endpoint_events_event_check CHECK (event IN ({$events}))");
    }
};
