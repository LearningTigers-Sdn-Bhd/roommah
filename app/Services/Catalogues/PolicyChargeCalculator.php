<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Models\Catalogues\RoomRevenuePolicy;
use Brick\Math\RoundingMode;
use Brick\Money\Currency;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Pure calculator for no-show, cancellation, early departure and late check-out charges, before tax.
 * Never queries the database or writes anything.
 */
final class PolicyChargeCalculator
{
    public function __construct(
        private CancellationSteps $cancellationSteps,
    ) {}

    public function calculate(RoomRevenuePolicy $policy, PolicyChargeInput $input): PolicyCharge
    {
        $zero = Money::zero($this->currencyOf($input));

        if ($this->cancellationSteps->usesSteps($policy)) {
            $step = $this->cancellationSteps->stepFor($this->cancellationSteps->of($policy), $input->daysBeforeArrival);

            if ($step === null) {
                return new PolicyCharge($zero);
            }

            if ($this->cancellationSteps->isFree($step)) {
                return new PolicyCharge($zero, withinFreeWindow: true);
            }

            $policy = $this->cancellationSteps->chargedAt($policy, $step);
        }

        if ($policy->charge_mode === PolicyChargeMode::Free) {
            return new PolicyCharge($zero);
        }

        $nights = $this->chargedNights($policy, $input);

        if ($nights === [] && $policy->applies_to === PolicyScope::UnusedNights) {
            return new PolicyCharge($zero);
        }

        return new PolicyCharge($this->amount($policy, $this->baseAmount($policy, $nights, $input->currentRate, $zero)));
    }

    /**
     * What the policy charges when the covered nights add up to `$base`. A fixed amount ignores `$base`.
     * Percent keeps estatell's exact two-step HalfUp rounding: multiply by percent, then divide by 100.
     */
    public function amount(RoomRevenuePolicy $policy, Money $base): Money
    {
        return match ($policy->charge_mode) {
            PolicyChargeMode::Free => Money::zero($base->getCurrency()),
            PolicyChargeMode::FixedAmount => Money::of((string) $policy->amount, $base->getCurrency()),
            PolicyChargeMode::Percentage => $base
                ->multipliedBy((string) $policy->percent, RoundingMode::HalfUp)
                ->dividedBy(100, RoundingMode::HalfUp),
        };
    }

    private function currencyOf(PolicyChargeInput $input): Currency
    {
        if ($input->bookedNights !== []) {
            return $input->bookedNights[0]->amount->getCurrency();
        }

        if ($input->currentRate !== null) {
            return $input->currentRate->getCurrency();
        }

        throw new InvalidArgumentException('At least one booked night or a current rate is required.');
    }

    /**
     * @return list<PolicyChargeNight>
     */
    private function chargedNights(RoomRevenuePolicy $policy, PolicyChargeInput $input): array
    {
        $nights = $input->bookedNights;
        usort($nights, static fn (PolicyChargeNight $first, PolicyChargeNight $second): int => $first->date <=> $second->date);

        return match ($policy->applies_to) {
            PolicyScope::FirstNight => array_slice($nights, 0, 1),
            PolicyScope::WholeStay => $nights,
            PolicyScope::OneCharge => array_slice($nights, -1),
            PolicyScope::UnusedNights => $this->unusedNights($nights, $input->newDeparture),
        };
    }

    /**
     * @param  list<PolicyChargeNight>  $nights
     * @return list<PolicyChargeNight>
     */
    private function unusedNights(array $nights, ?CarbonImmutable $newDeparture): array
    {
        if ($newDeparture === null) {
            throw new InvalidArgumentException('An Unused nights policy needs the new departure date.');
        }

        $cutoff = $newDeparture->toDateString();

        return array_values(array_filter(
            $nights,
            static fn (PolicyChargeNight $night): bool => $night->date->toDateString() >= $cutoff,
        ));
    }

    /**
     * @param  list<PolicyChargeNight>  $nights
     */
    private function baseAmount(RoomRevenuePolicy $policy, array $nights, ?Money $currentRate, Money $zero): Money
    {
        $booked = array_reduce(
            $nights,
            static fn (Money $sum, PolicyChargeNight $night): Money => $sum->plus($night->amount),
            $zero,
        );

        if ($policy->percent_basis !== PolicyRateBasis::CurrentRate || $nights === [] || $currentRate === null) {
            return $booked;
        }

        return $currentRate;
    }
}
