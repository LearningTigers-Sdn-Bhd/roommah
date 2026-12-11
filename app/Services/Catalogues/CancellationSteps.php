<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Pure helper for paid cancellation charge steps: "N or more days before arrival -> charge".
 * The step with the most days that the cancellation reaches applies; closer to arrival than
 * the last step, the last step applies. A 0 step is free.
 */
final class CancellationSteps
{
    public function usesSteps(RoomRevenuePolicy $policy): bool
    {
        return $policy->code === SystemTransactionCode::CancellationRevenue
            && $policy->charge_mode !== PolicyChargeMode::Free;
    }

    /**
     * Return already-loaded steps of a policy, most days first. Never runs a query.
     *
     * @return Collection<int, RoomRevenuePolicyStep>
     */
    public function of(RoomRevenuePolicy $policy): Collection
    {
        if (! $this->usesSteps($policy)) {
            return collect();
        }

        // No steps would mean no charge, so a forgotten eager load must not pass as a free cancellation.
        if (! $policy->relationLoaded('steps')) {
            throw new LogicException('Load the steps of a cancellation policy before reading them.');
        }

        return $policy->steps->sortByDesc('days_before')->values();
    }

    /**
     * @param  Collection<int, RoomRevenuePolicyStep>  $steps  Most days first.
     */
    public function stepFor(Collection $steps, int $daysBeforeArrival): ?RoomRevenuePolicyStep
    {
        return $steps->first(
            static fn (RoomRevenuePolicyStep $step): bool => $daysBeforeArrival >= $step->days_before,
        ) ?? $steps->last();
    }

    public function isFree(RoomRevenuePolicyStep $step): bool
    {
        return BigDecimal::of($step->amount ?? $step->percent ?? '0')->isZero();
    }

    /**
     * Return a copy of the policy with the step's charge in `amount` or `percent`.
     */
    public function chargedAt(RoomRevenuePolicy $policy, RoomRevenuePolicyStep $step): RoomRevenuePolicy
    {
        $charged = clone $policy;
        $charged->amount = $step->amount;
        $charged->percent = $step->percent;

        return $charged;
    }

    /**
     * The top run of 0 steps gives the free window threshold, or null when the top step charges.
     *
     * @param  Collection<int, RoomRevenuePolicyStep>  $steps  Most days first.
     */
    public function freeUntilDays(Collection $steps): ?int
    {
        $freeUntil = null;

        foreach ($steps as $step) {
            if (! $this->isFree($step)) {
                break;
            }

            $freeUntil = $step->days_before;
        }

        return $freeUntil;
    }

    /**
     * @param  Collection<int, RoomRevenuePolicyStep>  $steps  Most days first.
     */
    public function firstCharging(Collection $steps): ?RoomRevenuePolicyStep
    {
        return $steps->first(fn (RoomRevenuePolicyStep $step): bool => ! $this->isFree($step));
    }
}
