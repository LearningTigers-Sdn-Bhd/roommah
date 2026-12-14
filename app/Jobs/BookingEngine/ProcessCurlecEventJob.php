<?php

declare(strict_types=1);

namespace App\Jobs\BookingEngine;

use App\Actions\BookingEngine\ProcessCurlecEvent;
use App\Models\Payments\GatewayEvent;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Processes one saved Curlec event. When the booking is refused, the job waits and tries again, so a short problem heals
 * by itself. The event stays unprocessed if every try fails.
 */
final class ProcessCurlecEventJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $gatewayEventId) {}

    public function uniqueId(): string
    {
        return (string) $this->gatewayEventId;
    }

    public function handle(ProcessCurlecEvent $process): void
    {
        $event = GatewayEvent::query()->find($this->gatewayEventId);

        if ($event !== null && ! $process($event, $this->attempts() === 1)) {
            $this->release(60 * $this->attempts());
        }
    }
}
