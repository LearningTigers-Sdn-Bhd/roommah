<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes finished deliveries and their tries after 30 days. The attempts table is append-only, so this opts in
 * for one transaction only, with a setting the trigger checks.
 */
final class PruneWebhookDeliveriesCommand extends Command
{
    protected $signature = 'webhooks:prune';

    protected $description = 'Delete webhook delivery logs older than 30 days';

    public function handle(): int
    {
        $cutoff = CarbonImmutable::now()->subDays(30);
        $final = [WebhookDeliveryStatus::Delivered->value, WebhookDeliveryStatus::Refused->value, WebhookDeliveryStatus::Failed->value];

        DB::transaction(function () use ($cutoff, $final): void {
            DB::statement("SELECT set_config('roommah.webhook_prune', 'on', true)");
            $old = DB::table('webhook_deliveries')->where('created_at', '<', $cutoff)->whereIn('status', $final)->select('id');
            DB::table('webhook_delivery_attempts')->whereIn('webhook_delivery_id', $old)->delete();
            DB::table('webhook_deliveries')->whereIn('id', DB::table('webhook_deliveries')->where('created_at', '<', $cutoff)->whereIn('status', $final)->select('id'))->delete();
        });

        return self::SUCCESS;
    }
}
