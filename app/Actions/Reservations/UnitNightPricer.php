<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Data\Reservations\NewUnitData;
use App\Enums\Staff\PermissionEnum;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Prices a unit's nights on the server and enforces restriction and price-override permissions.
 */
final class UnitNightPricer
{
    public function __construct(
        private RateQuoteService $rateQuoteService,
        private RestrictionCheck $restrictionCheck,
    ) {}

    /**
     * @return array{
     *     nights: list<array<string, mixed>>,
     *     override_total: Money|null,
     *     restriction_override: array{reason: string, violations: list<string>}|null,
     * }|ReservationResult
     */
    public function price(
        ?User $actor,
        Reservation $reservation,
        RoomType $roomType,
        RatePlan $ratePlan,
        CarbonImmutable $arrival,
        CarbonImmutable $departure,
        NewUnitData $data,
        int $lineIndex,
        bool $fromChannel = false,
    ): array|ReservationResult {
        $restrictionOverride = null;

        if (! $fromChannel) {
            $violations = $this->restrictionCheck->violations($reservation->property_id, $ratePlan->id, $roomType->id, $arrival, $departure);

            if ($violations !== []) {
                $reason = trim((string) $data->restrictionOverrideReason);

                if ($reason === '') {
                    return ReservationResult::refused(ReservationResult::REFUSAL_RESTRICTED, $lineIndex);
                }

                if (! $this->hasPermission($actor, $reservation->property_id, PermissionEnum::RatesOverrideRestrictions)) {
                    return ReservationResult::refused(ReservationResult::REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED, $lineIndex);
                }

                $restrictionOverride = ['reason' => $reason, 'violations' => $violations];
            }
        }

        if ($data->overrideTotal !== null) {
            if (preg_match('/^\d+(\.\d{1,2})?$/', $data->overrideTotal) !== 1) {
                return ReservationResult::refused(ReservationResult::REFUSAL_OVERRIDE_INVALID, $lineIndex);
            }

            if (! $fromChannel && ! $this->hasPermission($actor, $reservation->property_id, PermissionEnum::ReservationsChangePrice)) {
                return ReservationResult::refused(ReservationResult::REFUSAL_PRICE_OVERRIDE_NOT_ALLOWED, $lineIndex);
            }

            if (trim((string) $data->overrideReason) === '') {
                return ReservationResult::refused(ReservationResult::REFUSAL_OVERRIDE_REASON_REQUIRED, $lineIndex);
            }
        }

        $quote = $data->packageNights ? RateQuote::quoted($data->packageNights) : $this->rateQuoteService->quote(new RateQuoteRequest(
            $ratePlan,
            $roomType,
            $arrival,
            $departure,
            $data->adults,
            $data->childAges,
            1,
        ));

        $unpricedChannelStay = $fromChannel && $data->overrideTotal !== null && $quote->isRefused();

        if ($quote->isRefused() && ! $unpricedChannelStay) {
            return ReservationResult::refused((string) $quote->refusal, $lineIndex, $quote->refusalDate);
        }

        $currency = $unpricedChannelStay
            ? $reservation->property->settings->currency
            : $quote->total->getCurrency();

        $overrideTotal = $data->overrideTotal === null
            ? null
            : Money::of($data->overrideTotal, $currency);

        if ($unpricedChannelStay) {
            $dates = [];

            for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
                $dates[] = $date->toDateString();
            }

            $overrides = $this->spread($overrideTotal, count($dates));
            $nights = array_map(
                static fn (string $date, int $index): array => [
                    'date' => $date,
                    'rate_plan_id' => $ratePlan->id,
                    'base_amount' => '0.00',
                    'extra_amount' => '0.00',
                    'supplement_amount' => '0.00',
                    'discount_amount' => '0.00',
                    'override_amount' => (string) $overrides[$index]->getAmount(),
                    'amount' => (string) $overrides[$index]->getAmount(),
                ],
                $dates,
                array_keys($dates),
            );

            return [
                'nights' => $nights,
                'override_total' => $overrideTotal,
                'restriction_override' => $restrictionOverride,
            ];
        }

        $overrides = $overrideTotal === null ? null : $this->spread($overrideTotal, count($quote->nights));

        $nights = array_map(
            static fn (NightPrice $night, int $index): array => [
                'date' => $night->date->toDateString(),
                'rate_plan_id' => $ratePlan->id,
                'base_amount' => (string) $night->base->getAmount(),
                'extra_amount' => (string) $night->extra->getAmount(),
                'supplement_amount' => (string) $night->supplement->getAmount(),
                'discount_amount' => (string) $night->discountAmount->getAmount(),
                'override_amount' => $overrides === null ? null : (string) $overrides[$index]->getAmount(),
                'amount' => (string) ($overrides === null ? $night->net() : $overrides[$index])->getAmount(),
            ],
            $quote->nights,
            array_keys($quote->nights),
        );

        return [
            'nights' => $nights,
            'override_total' => $overrideTotal,
            'restriction_override' => $restrictionOverride,
        ];
    }

    public function hasPermission(?User $actor, int $propertyId, PermissionEnum $permission): bool
    {
        if ($actor === null) {
            return false;
        }

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($propertyId);

        try {
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $actor->can($permission->value);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /**
     * Spread an override stay total evenly across nights (rounded down), placing remainder cents on the last night.
     *
     * @return list<Money>
     */
    private function spread(Money $total, int $nights): array
    {
        $even = $total->dividedBy($nights, RoundingMode::Down);
        $amounts = array_fill(0, $nights - 1, $even);
        $amounts[] = $total->minus($even->multipliedBy($nights - 1));

        return $amounts;
    }
}
