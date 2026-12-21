<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\Rates\PricingBasis;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAuditException;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\UnitNight;
use App\Services\Rates\Pricing\InclusionAllocator;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Spreads a package stay's price again so every uncharged night covers its inclusions. The stay total never
 * changes. When the uncharged nights cannot cover them, every night is spread again. Reads only.
 */
final class PackageNightRespread
{
    public const string REFUSAL_NOT_PACKAGE_NIGHT = 'not_package_night';

    public const string REFUSAL_BELOW_INCLUSIONS = 'package_below_inclusions';

    /** The posting refusal a package night gives when its price is less than its inclusions. */
    public const string CAUSE = 'discount_exceeds_room';

    public function __construct(private InclusionAllocator $allocator) {}

    public function appliesTo(NightAuditException $exception): bool
    {
        if ($exception->type !== AuditExceptionType::RoomCharge || $exception->message !== self::CAUSE || $exception->unit === null) {
            return false;
        }

        return $exception->unit->nights()->where('date', $exception->audit->businessDate->date->toDateString())
            ->whereHas('ratePlan', static fn ($plans) => $plans->where('pricing_basis', PricingBasis::Package->value))->exists();
    }

    public function forException(NightAuditException $exception): PackageNightRespreadResult
    {
        if ($exception->resolved_at !== null || $exception->unit === null) {
            return new PackageNightRespreadResult(refusal: 'exception_not_retried');
        }

        if (! $this->appliesTo($exception)) {
            return new PackageNightRespreadResult(refusal: self::REFUSAL_NOT_PACKAGE_NIGHT);
        }

        $unit = $exception->unit;
        $nights = $unit->nights()->orderBy('date')->get();
        $date = $exception->audit->businessDate->date->toDateString();
        $planId = $nights->first(static fn (UnitNight $night): bool => $night->date->toDateString() === $date)->rate_plan_id;
        $posted = FolioLine::query()->where('property_id', $exception->property_id)
            ->whereIn('idempotency_key', $nights->map(static fn (UnitNight $night): string => 'night:'.$night->id))
            ->pluck('idempotency_key')->all();
        [$charged, $unposted] = $nights->partition(static fn (UnitNight $night): bool => in_array('night:'.$night->id, $posted, true));

        $currency = $unit->property->loadMissing('settings')->settings->currency;
        $total = $this->sum($nights, $currency);
        $items = RatePlanInclusion::query()->where('property_id', $exception->property_id)->where('rate_plan_id', $planId)->get();
        $guests = $unit->adults + $unit->children;
        $firstId = $nights->first()->id;

        $amounts = $this->spread($this->sum($unposted, $currency), $unposted, $items, $guests, $firstId);

        if ($amounts !== null) {
            return new PackageNightRespreadResult(array_values($unposted->all()), $amounts, array_values($charged->all()), $total);
        }

        $amounts = $charged->isEmpty() ? null : $this->spread($total, $nights, $items, $guests, $firstId);

        return $amounts === null
            ? new PackageNightRespreadResult(total: $total, refusal: self::REFUSAL_BELOW_INCLUSIONS)
            : new PackageNightRespreadResult(array_values($nights->all()), $amounts, total: $total, wholeStay: true,
                chargedNightIds: array_values($charged->pluck('id')->all()));
    }

    /** @param Collection<int, UnitNight> $nights */
    private function sum(Collection $nights, string $currency): Money
    {
        return $nights->reduce(static fn (Money $sum, UnitNight $night): Money => $sum->plus($night->amount), Money::zero($currency));
    }

    /**
     * Each night gets its inclusions plus an equal share of the room money left. Null when the total is too small.
     *
     * @param  Collection<int, UnitNight>  $nights
     * @param  Collection<int, RatePlanInclusion>  $items
     * @return list<Money>|null
     */
    private function spread(Money $total, Collection $nights, Collection $items, int $guests, int $firstId): ?array
    {
        if ($nights->isEmpty()) {
            return null;
        }

        $zero = Money::zero($total->getCurrency());
        $included = $nights->values()->map(fn (UnitNight $night): Money => array_reduce(
            $this->allocator->lines($items, $zero, $guests, $night->id === $firstId),
            static fn (Money $sum, Money $line): Money => $sum->plus($line),
            $zero,
        ))->all();
        $room = array_reduce($included, static fn (Money $left, Money $cost): Money => $left->minus($cost), $total);

        if ($room->isNegative()) {
            return null;
        }

        $shares = $room->allocate(array_fill(0, count($included), 1), AllocationMode::FloorToFirst);

        return array_map(static fn (Money $cost, Money $share): Money => $cost->plus($share), $included, $shares);
    }
}
