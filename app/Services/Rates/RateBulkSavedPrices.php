<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Data\Rates\RateBulkPlanData;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

/**
 * Saved weekday placeholder prices for the bulk rate editor.
 */
final class RateBulkSavedPrices
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function preview(Property $property, array $input): array
    {
        $mode = $input['mode'];
        if ($mode === 'hours') {
            return ['hours' => $this->hours($input)];
        }
        $prices = $this->forRange($property, $input['from'], $input['to']);
        if ($mode === 'load') {
            $plans = $property->ratePlans()->active()->ordered()->with(['parent', 'roomTypes' => fn ($q) => $q->where('room_types.property_id', $property->id)])->get();

            return ['saved' => $prices, 'plans' => $plans->map(static fn (RatePlan $plan): RateBulkPlanData => RateBulkPlanData::fromModel($plan))->values()->all()];
        }
        if ($mode === 'saved') {
            return ['saved' => $prices];
        }
        $delta = $this->delta($input);
        foreach ($prices as $key => $week) {
            foreach ($week as $day => $amount) {
                if ($amount !== null) {
                    $prices[$key][$day] = $this->display($this->adjust(BigDecimal::of($amount), $mode, $delta));
                }
            }
        }

        return ['adjusted' => $prices];
    }

    /** @param array<string,mixed> $input */
    private function delta(array $input): BigDecimal
    {
        $value = BigDecimal::of($input['value']);

        return $input['direction'] === 'less' ? $value->negated() : $value;
    }

    private function adjust(BigDecimal $base, string $mode, BigDecimal $delta): BigDecimal
    {
        return $mode === 'percent' ? $base->multipliedBy($delta->dividedBy(100, 4)->plus(1)) : $base->plus($delta);
    }

    private function display(BigDecimal $value): string
    {
        if ($value->isGreaterThan('9999999999.99')) {
            throw ValidationException::withMessages(['value' => 'The adjusted price is too high. Use a smaller change.']);
        }

        return $value->isNegative() ? '0.00' : (string) $value->toScale(2, RoundingMode::HalfUp);
    }

    /** @param array<string,mixed> $input
     * @return array<int,string>
     */
    private function hours(array $input): array
    {
        $value = BigDecimal::of($input['first']);
        $delta = $this->delta($input);
        $cap = isset($input['cap']) ? BigDecimal::of($input['cap']) : null;
        $prices = [];
        for ($hour = (int) $input['start']; $hour <= (int) $input['end']; $hour++) {
            if ($hour > (int) $input['start']) {
                $value = $this->adjust($value, $input['unit'], $delta);
            }
            if ($cap !== null && $value->isGreaterThan($cap)) {
                $value = $cap;
            }
            if ($value->isNegative()) {
                $value = BigDecimal::zero();
            }
            $prices[$hour] = $this->display($value);
        }

        return $prices;
    }

    /**
     * @return array<string, array<int, string|null>> Keyed `{plan_id}|{room_type_id}`, then ISO weekday 1..7.
     */
    private function forRange(Property $property, string $from, string $to): array
    {
        $planIds = $property->ratePlans()->active()->pluck('id')->all();

        if ($planIds === []) {
            return [];
        }

        $prices = [];

        Rate::query()
            ->where('property_id', $property->id)
            ->whereIn('rate_plan_id', $planIds)
            ->whereBetween('date', [$from, $to])
            ->whereNotNull('amount')
            ->selectRaw('distinct on (rate_plan_id,room_type_id,extract(isodow from date)) rate_plan_id,room_type_id,date,amount')
            ->orderByRaw('rate_plan_id,room_type_id,extract(isodow from date),date')
            ->toBase()
            ->get()
            ->each(static function (object $row) use (&$prices): void {
                $key = $row->rate_plan_id.'|'.$row->room_type_id;
                $weekday = Date::parse((string) $row->date)->dayOfWeekIso;

                $prices[$key] ??= array_fill(1, 7, null);
                $prices[$key][$weekday] ??= (string) $row->amount;
            });

        return $prices;
    }
}
