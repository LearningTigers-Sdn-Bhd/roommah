<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Data\Catalogues\RoomRevenuePolicyPreviewData;
use App\Data\Catalogues\RoomRevenuePolicyPreviewLineData;
use App\Data\Catalogues\RoomRevenuePreviewData;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use Brick\Money\Money;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Shows what a policy would charge on a sample stay of three nights at 100.00, with the taxes of its code.
 * The policy does not need to be saved. The sample uses the booked rate, so Current rate shows the same figures.
 */
final class RoomRevenuePolicyPreview
{
    public const string SAMPLE_AMOUNT = '100';

    public const int SAMPLE_NIGHTS = 3;

    public function __construct(
        private PolicyChargeCalculator $calculator,
        private TaxCalculator $taxCalculator,
        private RoomRevenueTaxIds $roomRevenueTaxIds,
        private RoomRevenuePreview $roomRevenuePreview,
        private CancellationSteps $cancellationSteps,
    ) {}

    /**
     * @param  list<int>|null  $taxIds  Unsaved tax choice of a policy with its own taxes. Null uses the saved taxes of the policy.
     * @param  Collection<int, Tax>|null  $preloadedTaxes  Optional preloaded tax collection to avoid extra queries.
     */
    public function calculate(
        Property $property,
        RoomRevenuePolicy $policy,
        ?array $taxIds = null,
        ?Collection $preloadedTaxes = null,
    ): RoomRevenuePolicyPreviewData {
        if ($property->settings === null) {
            throw new InvalidArgumentException('The property settings must be loaded to calculate a policy preview.');
        }

        $night = Money::of(self::SAMPLE_AMOUNT, $property->settings->currency);
        $resolvedIds = $taxIds ?? $this->roomRevenueTaxIds->forPolicy($property, $policy);
        $taxes = $preloadedTaxes !== null
            ? $preloadedTaxes->whereIn('id', $resolvedIds)->values()
            : ($resolvedIds === [] ? collect() : $property->taxes()->whereKey($resolvedIds)->get());

        $lines = array_map(
            fn (array $case): RoomRevenuePolicyPreviewLineData => $this->line(
                $property,
                $case['policy'],
                $taxes,
                $case['label'],
                $case['free'],
                $case['base'],
                $night,
            ),
            $this->cases($policy, $night),
        );

        return new RoomRevenuePolicyPreviewData((string) $night->getAmount(), self::SAMPLE_NIGHTS, $lines);
    }

    /**
     * @return list<array{label: string, policy: RoomRevenuePolicy, free: bool, base: Money}>
     */
    private function cases(RoomRevenuePolicy $policy, Money $night): array
    {
        $base = $night->multipliedBy($this->nightsCovered($policy->applies_to));

        return match ($policy->code) {
            SystemTransactionCode::CancellationRevenue => $this->cancellationCases($policy, $base),
            SystemTransactionCode::NoShowRevenue => [['label' => __('Guest does not arrive'), 'policy' => $policy, 'free' => false, 'base' => $base]],
            SystemTransactionCode::EarlyDepartureRevenue => [['label' => __('Guest leaves after 1 of :nights nights', ['nights' => self::SAMPLE_NIGHTS]), 'policy' => $policy, 'free' => false, 'base' => $base]],
            default => [['label' => __('Guest checks out late'), 'policy' => $policy, 'free' => false, 'base' => $base]],
        };
    }

    /**
     * One case per step, at its days, and one on the arrival day when the last step starts earlier.
     *
     * @return list<array{label: string, policy: RoomRevenuePolicy, free: bool, base: Money}>
     */
    private function cancellationCases(RoomRevenuePolicy $policy, Money $base): array
    {
        $steps = $this->cancellationSteps->of($policy);

        if ($steps->isEmpty()) {
            return [['label' => __('Cancelled before arrival'), 'policy' => $policy, 'free' => false, 'base' => $base]];
        }

        $cases = array_values($steps->map(fn (RoomRevenuePolicyStep $step): array => [
            'label' => $this->daysLabel($step->days_before),
            'policy' => $this->cancellationSteps->chargedAt($policy, $step),
            'free' => $this->cancellationSteps->isFree($step),
            'base' => $base,
        ])->all());

        /** @var RoomRevenuePolicyStep $last */
        $last = $steps->last();

        if ($last->days_before > 0) {
            $cases[] = [
                'label' => $this->daysLabel(0),
                'policy' => $this->cancellationSteps->chargedAt($policy, $last),
                'free' => $this->cancellationSteps->isFree($last),
                'base' => $base,
            ];
        }

        return $cases;
    }

    private function daysLabel(int $days): string
    {
        return match ($days) {
            0 => __('Cancelled on the arrival day'),
            1 => __('Cancelled 1 day before arrival'),
            default => __('Cancelled :days days before arrival', ['days' => $days]),
        };
    }

    private function nightsCovered(PolicyScope $scope): int
    {
        return match ($scope) {
            PolicyScope::WholeStay => self::SAMPLE_NIGHTS,
            PolicyScope::UnusedNights => self::SAMPLE_NIGHTS - 1,
            PolicyScope::FirstNight, PolicyScope::OneCharge => 1,
        };
    }

    /**
     * @param  Collection<int, Tax>  $taxes
     */
    private function line(
        Property $property,
        RoomRevenuePolicy $policy,
        Collection $taxes,
        string $label,
        bool $free,
        Money $base,
        Money $night,
    ): RoomRevenuePolicyPreviewLineData {
        $amount = $free ? Money::zero($base->getCurrency()) : $this->calculator->amount($policy, $base);
        $steps = $this->steps($policy, $base, $amount, $free, $night);

        if ($amount->isZero()) {
            return new RoomRevenuePolicyPreviewLineData($label, true, null, null, null, $steps);
        }

        $local = $this->taxCalculator->calculateWithTaxes($property, $taxes, $amount, '1', $property->country_code);
        $foreign = $this->taxCalculator->calculateWithTaxes($property, $taxes, $amount, '1', $this->roomRevenuePreview->foreignNationality($property));

        return new RoomRevenuePolicyPreviewLineData(
            $label,
            false,
            (string) $amount->getAmount(),
            $local->isCalculated() ? (string) $local->grossAmount?->getAmount() : null,
            $foreign->isCalculated() ? (string) $foreign->grossAmount?->getAmount() : null,
            $steps,
            RoomRevenuePreviewData::fromCalculation(['sampleAmount' => $amount, 'localGuest' => $local, 'foreignGuest' => $foreign]),
        );
    }

    /**
     * @return list<string>
     */
    private function steps(RoomRevenuePolicy $policy, Money $base, Money $amount, bool $freeWindow, Money $night): array
    {
        $currency = $base->getCurrency()->getCurrencyCode();
        $zeroText = (string) Money::zero($base->getCurrency())->getAmount();
        $steps = [];

        if ($policy->code === SystemTransactionCode::EarlyDepartureRevenue) {
            $steps[] = __(':booked booked nights − 1 night stayed = :unused unused nights.', ['booked' => self::SAMPLE_NIGHTS, 'unused' => self::SAMPLE_NIGHTS - 1]);
        }

        if ($freeWindow) {
            $steps[] = __('Free at this step: :currency :zero.', ['currency' => $currency, 'zero' => $zeroText]);
        } elseif ($policy->charge_mode === PolicyChargeMode::Free) {
            $steps[] = __('Free policy: :currency :zero.', ['currency' => $currency, 'zero' => $zeroText]);
        } elseif ($policy->charge_mode === PolicyChargeMode::FixedAmount) {
            $steps[] = __('Fixed fee × 1 charge = :currency :amount.', ['currency' => $currency, 'amount' => (string) $amount->getAmount()]);
        } else {
            $nights = $this->nightsCovered($policy->applies_to);
            $steps[] = __($nights === 1 ? ':nights night × :currency :night = :currency :base.' : ':nights nights × :currency :night = :currency :base.', ['nights' => $nights, 'currency' => $currency, 'night' => (string) $night->getAmount(), 'base' => (string) $base->getAmount()]);
            $steps[] = __(':currency :base × :percent% = :currency :amount.', ['currency' => $currency, 'base' => (string) $base->getAmount(), 'percent' => $policy->percent, 'amount' => (string) $amount->getAmount()]);
        }

        if ($amount->isZero()) {
            $steps[] = __('No charge, so no taxes are added.');
        }

        return $steps;
    }
}
