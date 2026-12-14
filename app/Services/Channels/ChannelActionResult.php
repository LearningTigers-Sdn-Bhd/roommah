<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;

/**
 * The answer an action hands to its controller: whether it worked, what to tell the user, and whether trying again soon
 * is sensible. Actions never abort or throw for an expected refusal.
 */
final readonly class ChannelActionResult
{
    private function __construct(
        public bool $ok,
        public string $message,
        public bool $tryAgainLater = false,
    ) {}

    public static function ok(string $message): self
    {
        return new self(true, $message);
    }

    public static function failed(string $message): self
    {
        return new self(false, $message);
    }

    public static function failedForNow(string $message): self
    {
        return new self(false, $message, true);
    }

    /**
     * A provider call that could not be made: a limit or outage can be retried, a refusal cannot.
     */
    public static function fromProviderFailure(ChannexRetryLater|ChannexRequestFailed $exception, string $fallback): self
    {
        return $exception instanceof ChannexRetryLater
            ? self::failedForNow(__('Channex is busy or not reachable. Try again in a minute.'))
            : self::failed($fallback);
    }
}
