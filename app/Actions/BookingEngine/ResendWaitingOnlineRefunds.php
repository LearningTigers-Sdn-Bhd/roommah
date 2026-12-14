<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\Payments\GatewayRefundStatus;
use App\Jobs\BookingEngine\SendOnlineRefundJob;
use App\Models\Payments\GatewayRefund;

/**
 * Queue a Pending refund with no Curlec ID again, because Curlec was down or its balance was low. Returns how many were
 * queued. Running it again finds nothing more.
 */
final class ResendWaitingOnlineRefunds
{
    public function __invoke(): int
    {
        $queued = 0;

        GatewayRefund::query()
            ->where('status', GatewayRefundStatus::Pending->value)
            ->whereNull('gateway_refund_id')
            ->where('updated_at', '<=', now()->subMinutes(15))
            ->orderBy('id')
            ->each(function (GatewayRefund $refund) use (&$queued): void {
                $claimed = GatewayRefund::query()
                    ->whereKey($refund->id)
                    ->where('status', GatewayRefundStatus::Pending->value)
                    ->whereNull('gateway_refund_id')
                    ->where('updated_at', '<=', now()->subMinutes(15))
                    ->update(['updated_at' => now()]);

                if ($claimed === 1) {
                    SendOnlineRefundJob::dispatch($refund->id);
                    $queued++;
                }
            });

        return $queued;
    }
}
