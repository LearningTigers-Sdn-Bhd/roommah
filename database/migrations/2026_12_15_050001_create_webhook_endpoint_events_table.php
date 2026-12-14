<?php

declare(strict_types=1);

use App\Enums\Webhooks\WebhookEvent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoint_events', function (Blueprint $table): void {
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('event', 60);
            $table->primary(['webhook_endpoint_id', 'event']);
            $table->foreign(['webhook_endpoint_id', 'property_id'])->references(['id', 'property_id'])->on('webhook_endpoints')->cascadeOnDelete();
        });

        $events = implode(', ', array_map(fn (WebhookEvent $event): string => "'".$event->value."'", WebhookEvent::cases()));
        DB::statement("ALTER TABLE webhook_endpoint_events ADD CHECK (event IN ({$events}))");
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_endpoint_events');
    }
};
