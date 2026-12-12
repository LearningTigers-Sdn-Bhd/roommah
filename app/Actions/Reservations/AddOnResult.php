<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservations\UnitAddOn;

final readonly class AddOnResult
{
    public const string REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const string REFUSAL_CHARGE_ITEM_NOT_FOUND = 'charge_item_not_found';

    public const string REFUSAL_NIGHTLY_ITEM_FOR_DAY_USE = 'nightly_item_for_day_use';

    public const string REFUSAL_SERVICE_DATE_OUTSIDE_STAY = 'service_date_outside_stay';

    public const string REFUSAL_SERVICE_DATE_IN_PAST = 'service_date_in_past';

    public const string REFUSAL_QUANTITY_INVALID = 'quantity_invalid';

    public const string REFUSAL_AMOUNT_INVALID = 'amount_invalid';

    public const string REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED = 'amount_override_not_allowed';

    /**
     * @param  list<UnitAddOn>  $addOns
     */
    private function __construct(
        public array $addOns,
        public ?string $refusal,
    ) {}

    /**
     * @param  list<UnitAddOn>  $addOns
     */
    public static function added(array $addOns): self
    {
        return new self($addOns, null);
    }

    public static function refused(string $code): self
    {
        return new self([], $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
