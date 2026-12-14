<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\TransportRoute;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * A live property with Transportation on, a staff owner, a rate plan and one confirmed stay.
 */
final class TransportationTestHelper
{
    /**
     * @param  list<TransportMode>  $modes
     * @return array{property: Property, staff: User, plan: RatePlan, unit: ReservationUnit}
     */
    public static function world(array $modes = [TransportMode::Boat, TransportMode::Road]): array
    {
        $property = PropertyTestHelper::createProperty(live: true);

        if ($modes !== []) {
            Feature::for($property)->activate(Transportation::class, array_map(static fn (TransportMode $mode): string => $mode->value, $modes));
        }

        $plan = RatePlan::factory()->for($property)->create();
        $unit = ReservationUnit::factory()->create([
            'property_id' => $property->id, 'rate_plan_id' => $plan->id, 'arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16', 'adults' => 2, 'children' => 0,
        ]);

        return ['property' => $property, 'staff' => PropertyTestHelper::addStaff($property), 'plan' => $plan, 'unit' => $unit];
    }

    /**
     * A Transport charge item with a fixed price: a fare.
     */
    public static function fare(Property $property, string $name, ChargingUnit $unit = ChargingUnit::PerGuest, string $price = '50.00'): ChargeItem
    {
        $code = TransactionCode::factory()->create(['property_id' => $property->id, 'name' => $name, 'category' => TransactionCategory::Transport]);

        return ChargeItem::factory()->create([
            'property_id' => $property->id, 'transaction_code_id' => $code->id, 'name' => $name,
            'charging_unit' => $unit, 'default_amount' => $price, 'allow_override' => false,
        ]);
    }

    public static function road(Property $property, ?ChargeItem $perPerson = null, ?ChargeItem $private = null): TransportRoute
    {
        return TransportRoute::factory()->create([
            'property_id' => $property->id,
            'per_person_charge_item_id' => $perPerson?->id,
            'private_charge_item_id' => $private?->id,
        ]);
    }
}
