<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Services\Rates\Pricing\NightPrice;
use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * The priced nights of a stay and their totals, or a specific refusal reason with the affected date.
 */
final readonly class RateQuote
{
    public const string REFUSAL_INVALID_STAY = 'invalid_stay';

    public const string REFUSAL_ADULTS_REQUIRED = 'adults_required';

    public const string REFUSAL_BEDS_REQUIRED = 'beds_required';

    public const string REFUSAL_PLAN_ARCHIVED = 'plan_archived';

    public const string REFUSAL_PLAN_NOT_NIGHTLY = 'plan_not_nightly';

    public const string REFUSAL_PLAN_NOT_DAY_USE = 'plan_not_day_use';

    public const string REFUSAL_NO_HOUR_PRICE = 'no_hour_price';

    public const string REFUSAL_HOURS_NOT_SOLD = 'hours_not_sold';

    public const string REFUSAL_RESTRICTED = 'restricted';

    public const string REFUSAL_ROOM_TYPE_NOT_SOLD = 'room_type_not_sold';

    public const string REFUSAL_RATE_MISSING = 'rate_missing';

    public const string REFUSAL_CHILD_PRICE_MISSING = 'child_price_missing';

    /**
     * @param  list<NightPrice>  $nights
     */
    private function __construct(
        public array $nights,
        public ?Money $total,
        public ?Money $discountAmount,
        public ?string $refusal,
        public ?CarbonInterface $refusalDate,
    ) {}

    /**
     * @param  non-empty-list<NightPrice>  $nights
     */
    public static function quoted(array $nights): self
    {
        $zero = Money::zero($nights[0]->base->getCurrency());
        $total = $zero;
        $discount = $zero;

        foreach ($nights as $night) {
            $total = $total->plus($night->net());
            $discount = $discount->plus($night->discountAmount);
        }

        return new self($nights, $total, $discount, null, null);
    }

    public static function refused(string $reason, ?CarbonInterface $date = null): self
    {
        return new self([], null, null, $reason, $date);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
