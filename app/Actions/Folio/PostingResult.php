<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Folio\FolioLine;

/**
 * Result of a folio posting or reversal action: written/replayed lines or a refusal code.
 */
final readonly class PostingResult
{
    public const string REFUSAL_NO_BUSINESS_DATE = 'no_business_date';

    public const string REFUSAL_UNIT_NOT_POSTABLE = 'unit_not_postable';

    public const string REFUSAL_CHARGE_NOT_FOUND = 'charge_not_found';

    public const string REFUSAL_QUANTITY_INVALID = 'quantity_invalid';

    public const string REFUSAL_AMOUNT_INVALID = 'amount_invalid';

    public const string REFUSAL_IDEMPOTENCY_KEY_INVALID = 'idempotency_key_invalid';

    public const string REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED = 'amount_override_not_allowed';

    public const string REFUSAL_UNIT_NOT_ON_FOLIO = 'unit_not_on_folio';

    public const string REFUSAL_FOLIO_NOT_OPEN = 'folio_not_open';

    public const string REFUSAL_LINE_IS_CHILD = 'line_is_child';

    public const string REFUSAL_ALREADY_REVERSED = 'already_reversed';

    public const string REFUSAL_LINE_IS_REVERSAL = 'line_is_reversal';

    public const string REFUSAL_PAYMENT_LINE = 'payment_line';

    public const string REFUSAL_NIGHT_NOT_FOUND = 'night_not_found';

    public const string REFUSAL_NIGHT_BEFORE_GO_LIVE = 'night_before_go_live';

    public const string REFUSAL_SERVICE_DATE_INVALID = 'service_date_invalid';

    public const string REFUSAL_TAX_NOT_AVAILABLE = 'tax_not_available';

    public const string REFUSAL_DISCOUNT_EXCEEDS_ROOM = 'discount_exceeds_room';

    public const string REFUSAL_MISSING_TRANSACTION_CODE = 'missing_transaction_code';

    public const string REFUSAL_MISSING_PRICING_CONFIG = 'missing_pricing_config';

    /**
     * @param  list<FolioLine>  $lines
     */
    private function __construct(
        public array $lines,
        public bool $replayed,
        public ?string $refusal,
        public ?string $message = null,
    ) {}

    /**
     * @param  list<FolioLine>  $lines
     */
    public static function posted(array $lines): self
    {
        return new self($lines, false, null);
    }

    /**
     * @param  list<FolioLine>  $lines
     */
    public static function replayed(array $lines): self
    {
        return new self($lines, true, null);
    }

    public static function refused(string $refusal, ?string $message = null): self
    {
        return new self([], false, $refusal, $message);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }

    public function line(): ?FolioLine
    {
        return $this->lines[0] ?? null;
    }
}
