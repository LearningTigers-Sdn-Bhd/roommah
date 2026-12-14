<?php

declare(strict_types=1);

namespace App\Integrations\Webhooks;

/** The answer to one try. A null status means no answer came back. */
final readonly class WebhookResponse
{
    public function __construct(
        public ?int $status,
        public ?string $error,
        public int $durationMs,
    ) {}

    public function succeeded(): bool
    {
        return $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    /** 4xx other than 408 and 429 is a refusal. Everything else with no 2xx is worth another try. */
    public function refused(): bool
    {
        return $this->status !== null && $this->status >= 400 && $this->status < 500 && ! in_array($this->status, [408, 429], true);
    }
}
