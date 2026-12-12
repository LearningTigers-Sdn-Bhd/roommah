<?php

declare(strict_types=1);

namespace App\Services\Folio;

/**
 * Result of quoting a single unit night: the charge lines to post, or a refusal code.
 */
final readonly class NightQuote
{
    public const string REFUSAL_DISCOUNT_EXCEEDS_ROOM = 'discount_exceeds_room';

    /**
     * @param  list<QuotedCharge>  $charges
     */
    private function __construct(
        public array $charges,
        public ?string $refusal,
    ) {}

    /**
     * @param  non-empty-list<QuotedCharge>  $charges
     */
    public static function calculated(array $charges): self
    {
        return new self($charges, null);
    }

    public static function refused(string $refusal): self
    {
        return new self([], $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }

    public function taxRefusal(): ?string
    {
        foreach ($this->charges as $charge) {
            if (! $charge->tax->isCalculated()) {
                return $charge->tax->refusalReason;
            }
        }

        return null;
    }
}
