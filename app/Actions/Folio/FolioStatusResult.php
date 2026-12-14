<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Folio\Folio;

/**
 * Outcome of closing, reopening, or voiding a folio.
 */
final readonly class FolioStatusResult
{
    public const string REFUSAL_NOT_OPEN = 'not_open';

    public const string REFUSAL_NOT_CLOSED = 'not_closed';

    public const string REFUSAL_BALANCE_NOT_ZERO = 'balance_not_zero';

    public const string REFUSAL_UNITS_IN_HOUSE = 'units_in_house';

    public const string REFUSAL_RECEIVES_SCHEDULED = 'folio_receives_scheduled_charges';

    public const string REFUSAL_FOLIO_LOCKED = 'folio_locked';

    public const string REFUSAL_FOLIO_HAS_LINES = 'folio_has_lines';

    public const string REFUSAL_ONLINE_REFUND_PENDING = 'online_refund_pending';

    private function __construct(
        public ?Folio $folio,
        public ?string $refusal,
        public ?string $invoiceNumber = null,
        public ?string $reason = null,
    ) {}

    public static function ok(Folio $folio, ?string $invoiceNumber = null): self
    {
        return new self($folio, null, $invoiceNumber);
    }

    public static function refused(string $code, ?string $reason = null): self
    {
        return new self(null, $code, null, $reason);
    }

    public function isOk(): bool
    {
        return $this->refusal === null;
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
