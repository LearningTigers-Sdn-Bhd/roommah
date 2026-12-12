<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

final readonly class NightPriceResult
{
    public const string REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const string REFUSAL_DAY_USE_UNIT = 'day_use_unit';

    public const string REFUSAL_NIGHTS_INVALID = 'nights_invalid';

    public const string REFUSAL_PRICE_INVALID = 'price_invalid';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    public const string REFUSAL_PERMISSION_DENIED = 'price_override_not_allowed';

    public const string REFUSAL_PREVIEW_STALE = 'preview_stale';

    private function __construct(
        public int $changed,
        public int $corrected,
        public ?string $refusal,
    ) {}

    public static function done(int $changed, int $corrected): self
    {
        return new self($changed, $corrected, null);
    }

    public static function refused(string $code): self
    {
        return new self(0, 0, $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
