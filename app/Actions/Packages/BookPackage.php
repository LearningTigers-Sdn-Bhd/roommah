<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Actions\Guests\CreateGuest;
use App\Actions\Reservations\CreateReservation;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\NewUnitData;
use App\Enums\Reservations\BookingSourceType;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Packages\PackageItinerary;
use App\Services\Packages\PackageQuote;
use App\Services\Rates\Pricing\InclusionAllocator;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\Pricing\QuoteRefused;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BookPackage
{
    public function __construct(private CreateReservation $create, private CreateGuest $createGuest, private PackageQuote $quote, private PackageItinerary $itinerary, private BookActivities $activities, private InclusionAllocator $allocator) {}

    /** @param array<string,mixed> $input */
    public function __invoke(User $actor, Property $seller, array $input): Reservation
    {
        return DB::transaction(function () use ($actor, $seller, $input): Reservation {
            $plan = RatePlan::query()->where('property_id', $seller->id)->active()->lockForUpdate()->findOrFail((int) $input['rate_plan_id']);
            $guest = Guest::query()->where('property_id', $seller->id)->notMerged()->whereNull('anonymized_at')->findOrFail((int) $input['guest_id']);
            $legs = $this->itinerary->legs($plan) ?: [['leg_property_id' => $seller->id, 'default_nights' => $plan->fixed_nights]];
            $this->itinerary->validate($actor, $plan, $legs);
            $amounts = $this->quote->calculate($plan, $input)['amounts'];
            $date = CarbonImmutable::parse($input['arrival']);
            $stays = $external = [];
            foreach ($legs as $order => $leg) {
                $end = $date->addDays((int) $leg['default_nights']);
                $id = $leg['leg_property_id'];
                if (! $id) {
                    $external[] = ['leg_order' => $order, 'hotel_name' => $leg['third_party_name'], 'arrival_date' => $date, 'departure_date' => $end];
                } else {
                    $local = $id === $seller->id;
                    $property = $local ? $seller : $this->itinerary->partner($actor, $seller, $id);
                    $rate = $local ? $plan : RatePlan::query()->where('property_id', $id)->where('is_complimentary', true)->active()->lockForUpdate()->findOrFail((int) $leg['partner_rate_plan_id']);
                    $stay = $this->reserve($actor, $rate, $local ? $guest : ($this->createGuest)($actor, $property, $guest->only(['full_name', 'nationality_code'])), $date, $end, $input['rooms'], $local ? $amounts : []);
                    $stays[$order] = $stay;
                    if ($local) {
                        $sale = $stay;
                    }
                }
                $date = $end;
            }
            if (! isset($sale)) {
                throw ValidationException::withMessages(['legs' => __('Include a stay at the selling property.')]);
            }
            $this->link($sale, $stays, $external);
            ($this->activities)($actor, $sale, $plan, $input['activity_ids'] ?? null);

            return $sale;
        }, 3);
    }

    /** @param list<array<string,mixed>> $rooms
     * @param  list<string>  $amounts
     */
    private function reserve(User $actor, RatePlan $plan, Guest $booker, CarbonImmutable $date, CarbonImmutable $end, array $rooms, array $amounts): Reservation
    {
        $source = BookingSource::query()->where('property_id', $plan->property_id)->where('type', BookingSourceType::Direct)->where('is_active', true)->orderBy('id')->firstOrFail();
        $lines = [];
        $length = (int) $date->diffInDays($end);
        $currency = $plan->property->settings->currency;
        $zero = Money::zero($currency);
        foreach ($rooms as $i => $room) {
            $type = $amounts ? $room['room_type_id'] : ($room['partner_rooms'][$plan->property_id] ?? null);
            abort_unless($type, 404);
            $ages = array_values(array_map('intval', $room['child_ages'] ?? []));
            $total = Money::of($amounts[$i] ?? '0.00', $currency);
            $nights = [];
            foreach ($total->allocate(array_fill(0, $length, 1), AllocationMode::FloorToFirst) as $index => $share) {
                $nights[] = NightPrice::of($date->addDays($index), $share, $zero, $zero);
            }
            try {
                if ($nights && $amounts) {
                    $nights = $this->allocator->fit($plan, $nights, (int) $room['adults'] + count($ages));
                }
            } catch (QuoteRefused) {
                throw ValidationException::withMessages(['rooms' => __('The stay cannot cover the included items. Check package prices.')]);
            }
            $lines[] = new NewUnitData((int) $type, $plan->id, $date, $end, adults: (int) $room['adults'], childAges: $ages, packageNights: $nights);
        }
        $result = ($this->create)($actor, $plan->property, new NewReservationData($booker->id, $source, $lines));
        if (! $result->reservation) {
            throw ValidationException::withMessages(['rooms' => __('Check room availability and package restrictions.').' '.$result->refusal]);
        }

        return $result->reservation;
    }

    /** @param array<int,Reservation> $stays
     * @param  list<array<string,mixed>>  $external
     */
    private function link(Reservation $sale, array $stays, array $external): void
    {
        $group = (string) Str::uuid();
        foreach ($stays as $order => $stay) {
            DB::table('package_stays')->insert(['property_id' => $stay->property_id, 'reservation_id' => $stay->id, 'selling_property_id' => $sale->property_id, 'selling_reservation_id' => $sale->id, 'package_group_id' => $group, 'leg_order' => $order]);
        }
        foreach ($external as $leg) {
            DB::table('package_external_legs')->insert([...$leg, 'property_id' => $sale->property_id, 'selling_reservation_id' => $sale->id]);
        }
    }
}
