<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Rates\GuestAges;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class PackageQuote
{
    public function __construct(private RateQuoteService $rates, private CompanyRateAccess $access) {}

    /** @param array<string,mixed> $input
     * @return array{total:string,amounts:list<string>}
     */
    public function forProperty(Property $property, array $input): array
    {
        $plan = RatePlan::query()->where('property_id', $property->id)->active()->findOrFail((int) $input['rate_plan_id']);

        return $this->calculate($plan, $input);
    }

    /** @param array<string,mixed> $input
     * @return array{total:string,amounts:list<string>}
     */
    public function calculate(RatePlan $plan, array $input): array
    {
        abort_unless($plan->fixed_nights > 0 && $this->access->deskAllows($plan, null), 404);
        $start = CarbonImmutable::parse($input['arrival']);
        $pricing = $plan->parent_rate_plan_id === null ? $plan : $plan->parent()->where('property_id', $plan->property_id)->firstOrFail();
        $free = $pricing->childPrices()->where('pricing', AgeBandPricing::Free)->pluck('property_age_group_id')->all();
        $rooms = $input['rooms'];
        [$adults,$groups] = GuestAges::mapAges($plan->property_id, (int) array_sum(array_column($rooms, 'adults')), array_values(array_map('intval', array_merge(...array_column($rooms, 'child_ages')))));
        $pax = $adults + count(array_diff($groups, $free));
        $types = RoomType::query()->where('property_id', $plan->property_id)->active()->whereIn('id', array_column($rooms, 'room_type_id'))->get()->keyBy('id');
        $total = Money::zero($plan->property->settings->currency);
        $amounts = [];
        foreach ($rooms as $i => $line) {
            $type = $types->get($line['room_type_id']);
            abort_unless($type !== null, 404);
            $ages = array_values(array_map('intval', $line['child_ages'] ?? []));
            $quote = $this->rates->quote(new RateQuoteRequest($plan, $type, $start, $start->addDays((int) $plan->fixed_nights), (int) $line['adults'], $ages, 1, $pax));
            if (! $quote->total) {
                throw ValidationException::withMessages(["rooms.$i" => __('No package price for this party. Check the dates and age bands.').' '.$quote->refusal]);
            }
            $total = $total->plus($quote->total);
            $amounts[] = (string) $quote->total->getAmount();
        }

        return ['total' => (string) $total->getAmount(), 'amounts' => $amounts];
    }
}
