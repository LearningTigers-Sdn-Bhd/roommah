<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Actions\Notifications\ApplyMailDeliveryEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Retries a delivery webhook event whose mail_events row has not been saved yet,
 * a few times over ~1 minute, then drops it quietly.
 */
final class RetryMailDeliveryEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 15;

    /**
     * Delays between attempts (~60s total).
     *
     * @var list<int>
     */
    public const array DELAYS = [5, 15, 40];

    public function __construct(
        public readonly string $type,
        public readonly string $providerMessageId,
        public readonly ?string $reason = null,
    ) {}

    public function handle(ApplyMailDeliveryEvent $applyDeliveryEvent): void
    {
        $outcome = $applyDeliveryEvent($this->type, $this->providerMessageId, $this->reason);

        if ($outcome !== 'missing') {
            return;
        }

        $attempt = $this->attempts();
        $delayIndex = $attempt - 1;

        if (isset(self::DELAYS[$delayIndex])) {
            $this->release(self::DELAYS[$delayIndex]);
        }
    }
}
