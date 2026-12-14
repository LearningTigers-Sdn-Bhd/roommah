<?php

declare(strict_types=1);

namespace App\Jobs\BookingEngine;

use App\Actions\BookingEngine\SendOnlineRefund;
use App\Models\Payments\GatewayRefund;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one Pending refund to Curlec, outside the request that asked for it. A try that fails stays Pending, and the
 * scheduled `ResendWaitingOnlineRefunds` queues it again, so this job does not retry by itself.
 */
final class SendOnlineRefundJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 25;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $gatewayRefundId) {}

    public function uniqueId(): string
    {
        return (string) $this->gatewayRefundId;
    }

    public function handle(SendOnlineRefund $send): void
    {
        $refund = GatewayRefund::query()->find($this->gatewayRefundId);

        if ($refund !== null) {
            $send($refund);
        }
    }
}
