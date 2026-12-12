<?php

declare(strict_types=1);

namespace App\Actions\Folio;

/**
 * Result of waiving or un-waiving taxes on a reservation unit.
 */
final readonly class TaxWaiverResult
{
    public const string REFUSAL_UNIT_NOT_WAIVABLE = 'unit_not_waivable';

    public const string REFUSAL_TAX_NOT_FOUND = 'tax_not_found';

    public const string REFUSAL_TAX_NOT_WAIVABLE = 'tax_not_waivable';

    public const string REFUSAL_TAX_NOT_APPLICABLE = 'tax_not_applicable';

    public const string REFUSAL_ALREADY_WAIVED = 'already_waived';

    public const string REFUSAL_WAIVER_NOT_FOUND = 'waiver_not_found';

    private function __construct(
        public int $reversedLines,
        public ?string $refusal,
    ) {}

    public static function done(int $reversedLines = 0): self
    {
        return new self($reversedLines, null);
    }

    public static function refused(string $refusal): self
    {
        return new self(0, $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
