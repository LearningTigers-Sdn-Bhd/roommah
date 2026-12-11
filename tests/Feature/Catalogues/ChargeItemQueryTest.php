<?php

declare(strict_types=1);

use App\Models\Catalogues\ChargeItem;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

test('the charge item list query count does not grow with the number of items', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $count = function () use ($property, $owner): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)
            ->get(route('catalogues.charge-items.index', $property))
            ->assertOk();

        return count(DB::getQueryLog());
    };

    ChargeItem::factory()->count(2)->create(['property_id' => $property->id]);
    $count();
    $small = $count();
    ChargeItem::factory()->count(18)->create(['property_id' => $property->id]);
    $large = $count();

    expect($large)->toBe($small);
});
