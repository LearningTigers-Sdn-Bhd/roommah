<?php

declare(strict_types=1);

use App\Enums\Owners\CostScope;
use App\Enums\Reservations\UnitStatus;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Services\Owners\CostAllocator;
use App\Services\Owners\CostShare;
use App\Services\Owners\MonthContext;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\OwnersTestHelper;

function allocate(Property $property, string $month = '2026-03-01'): MonthContext
{
    return app(CostAllocator::class)->prepare($property->id, CarbonImmutable::parse($month));
}

function ownerCents(MonthContext $context, int $ownershipId): string
{
    return (string) array_reduce($context->sharesOf($ownershipId), fn (BigInteger $sum, CostShare $share) => $sum->plus($share->cents), BigInteger::zero());
}

/**
 * Owner parts plus the operator part, for every cost: the sen must add up to the whole cost.
 */
function reconciled(MonthContext $context): bool
{
    $owners = [];
    foreach ($context->ownerShares as $shares) {
        foreach ($shares as $share) {
            $owners[$share->costId] = ($owners[$share->costId] ?? BigInteger::zero())->plus($share->cents);
        }
    }

    foreach ($context->costCents as $costId => $cents) {
        $sum = ($owners[$costId] ?? BigInteger::zero())->plus($context->operatorCents[$costId]);
        if (! $sum->isEqualTo($cents)) {
            return false;
        }
    }

    return true;
}

test('RM100.00 shared by three owned units is exactly RM100.00, with the extra sen on the lowest room', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $contracts = [];
    foreach ($rooms as $index => $room) {
        $contracts[$index] = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'Owner '.$index), $room, '2026-01-01');
    }
    PropertyCost::factory()->for($property)->create(['amount' => '100.00']);

    $context = allocate($property);

    expect([ownerCents($context, $contracts[0]->id), ownerCents($context, $contracts[1]->id), ownerCents($context, $contracts[2]->id)])->toBe(['3334', '3333', '3333'])
        ->and((string) $context->operatorCents[array_key_first($context->operatorCents)])->toBe('0')
        ->and(reconciled($context))->toBeTrue();
});

test('the same sen are shared whichever owners are read: one at a time or all together', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $ids = [];
    foreach ($rooms as $index => $room) {
        $ids[] = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'Owner '.$index), $room)->id;
    }
    PropertyCost::factory()->for($property)->create(['amount' => '100.00']);

    $first = allocate($property);
    $second = allocate($property);

    foreach ($ids as $id) {
        expect(ownerCents($second, $id))->toBe(ownerCents($first, $id));
    }
});

test('units nobody owns leave their part with the operator, and the whole still reconciles', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $owned = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property), $rooms[0]);
    $cost = PropertyCost::factory()->for($property)->create(['amount' => '100.00']);

    $context = allocate($property);

    expect(ownerCents($context, $owned->id))->toBe('3334')
        ->and((string) $context->operatorCents[$cost->id])->toBe('6666')
        ->and(reconciled($context))->toBeTrue();
});

test('an ownership of part of the month carries only its days, the operator keeps the rest', function () {
    // March 2026 has 31 days. The owner holds 14 of them (1 to 14 March) of the only room: 14/31 of RM310.00 is RM140.00.
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $held = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property), $rooms[0], '2026-01-01', '2026-03-14');
    $cost = PropertyCost::factory()->for($property)->create(['amount' => '310.00']);

    $context = allocate($property);

    expect(ownerCents($context, $held->id))->toBe('14000')
        ->and((string) $context->operatorCents[$cost->id])->toBe('17000')
        ->and(reconciled($context))->toBeTrue();
});

test('a handover in the middle of the month splits one room between two owners without losing a sen', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $old = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'Old'), $rooms[0], '2026-01-01', '2026-03-14');
    $new = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'New'), $rooms[0], '2026-03-15');
    $cost = PropertyCost::factory()->for($property)->create(['amount' => '230.00']);

    $context = allocate($property);

    // 14 and 17 days of 31: 230.00 x 14/31 = 103.87 and x 17/31 = 126.13, exactly as the estatell worked example.
    expect(ownerCents($context, $old->id))->toBe('10387')
        ->and(ownerCents($context, $new->id))->toBe('12613')
        ->and((string) $context->operatorCents[$cost->id])->toBe('0')
        ->and(reconciled($context))->toBeTrue();
});

test('a handover on every day of the month still reconciles to the sen', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    PropertyCost::factory()->for($property)->create(['amount' => '0.07']);

    for ($day = 1; $day <= 30; $day++) {
        $a = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'A'.$day), $rooms[0], '2026-01-01', sprintf('2026-03-%02d', $day));
        $b = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'B'.$day), $rooms[0], sprintf('2026-03-%02d', $day + 1));

        expect(reconciled(allocate($property)))->toBeTrue();

        $a->delete();
        $b->delete();
    }
});

test('one owner of several units carries each unit part separately', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $owner = OwnersTestHelper::owner($property);
    $one = OwnersTestHelper::contract($property, $owner, $rooms[0]);
    $two = OwnersTestHelper::contract($property, $owner, $rooms[1]);
    PropertyCost::factory()->for($property)->create(['amount' => '90.00']);

    $context = allocate($property);

    expect(ownerCents($context, $one->id))->toBe('3000')->and(ownerCents($context, $two->id))->toBe('3000');
});

test('a cost for one chosen unit gives that unit all of it', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $one = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'One'), $rooms[0]);
    $two = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'Two'), $rooms[1]);
    $cost = PropertyCost::factory()->for($property)->create(['amount' => '55.55', 'scope' => CostScope::ChosenUnits]);
    $cost->rooms()->attach($rooms[1]->id, ['property_id' => $property->id]);

    $context = allocate($property);

    expect(ownerCents($context, $one->id))->toBe('0')->and(ownerCents($context, $two->id))->toBe('5555');
});

test('booked nights weigh the shares and unbooked rooms carry nothing', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $contracts = [];
    foreach ($rooms as $index => $room) {
        $contracts[$index] = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'O'.$index), $room);
    }
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-05');
    OwnersTestHelper::night($property, $rooms[1], '2026-03-10', '2026-03-11');
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);

    $context = allocate($property);

    // 3 nights and 1 night: 75.00 and 25.00. The room with no night carries nothing.
    expect(ownerCents($context, $contracts[0]->id))->toBe('7500')
        ->and(ownerCents($context, $contracts[1]->id))->toBe('2500')
        ->and(ownerCents($context, $contracts[2]->id))->toBe('0')
        ->and(reconciled($context))->toBeTrue();
});

test('cancelled and no-show nights do not weigh a share, nights of other months do not either', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(2);
    $a = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'A'), $rooms[0]);
    $b = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'B'), $rooms[1]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-04');
    OwnersTestHelper::night($property, $rooms[1], '2026-03-05', '2026-03-10', status: UnitStatus::Cancelled);
    OwnersTestHelper::night($property, $rooms[1], '2026-04-05', '2026-04-10');
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);

    $context = allocate($property);

    expect(ownerCents($context, $a->id))->toBe('10000')->and(ownerCents($context, $b->id))->toBe('0');
});

test('with no booked night in the pool, by-nights falls back to equal shares', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(2);
    $a = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'A'), $rooms[0]);
    $b = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'B'), $rooms[1]);
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);

    $context = allocate($property);

    expect(ownerCents($context, $a->id))->toBe('5000')->and(ownerCents($context, $b->id))->toBe('5000');
});

test('several costs at once each reconcile on their own', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    foreach ($rooms as $index => $room) {
        OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'O'.$index), $room);
    }
    foreach (['10.01', '33.33', '0.01', '1234.57'] as $amount) {
        PropertyCost::factory()->for($property)->create(['amount' => $amount]);
    }

    $context = allocate($property);

    expect($context->costCents)->toHaveCount(4)->and(reconciled($context))->toBeTrue();
});

test('a one-off cost applies in its own month only', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $contract = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property), $rooms[0]);
    PropertyCost::factory()->for($property)->create(['amount' => '40.00', 'starts_on' => '2026-03-01']);

    expect(ownerCents(allocate($property, '2026-02-01'), $contract->id))->toBe('0')
        ->and(ownerCents(allocate($property, '2026-03-01'), $contract->id))->toBe('4000')
        ->and(ownerCents(allocate($property, '2026-04-01'), $contract->id))->toBe('0');
});

test('a monthly cost covers its first month in full and its last month in full, and nothing after', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $contract = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property), $rooms[0], '2026-01-01');
    PropertyCost::factory()->for($property)->monthly('2026-03-01', '2026-05-31')->create(['amount' => '40.00']);

    $cents = fn (string $month) => ownerCents(allocate($property, $month), $contract->id);

    expect($cents('2026-02-01'))->toBe('0')
        ->and($cents('2026-03-01'))->toBe('4000')
        ->and($cents('2026-05-01'))->toBe('4000')
        ->and($cents('2026-06-01'))->toBe('0');
});

test('an open-ended monthly cost never stops, an archived cost is out of every new calculation', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $contract = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property), $rooms[0], '2026-01-01');
    PropertyCost::factory()->for($property)->monthly('2026-01-01')->create(['amount' => '40.00']);
    PropertyCost::factory()->for($property)->archived()->create(['amount' => '999.00', 'starts_on' => '2026-03-01']);

    expect(ownerCents(allocate($property, '2027-08-01'), $contract->id))->toBe('4000')
        ->and(ownerCents(allocate($property, '2026-03-01'), $contract->id))->toBe('4000');
});

test('a bed room type and an archived room are not in the pool, another property is ignored', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(2);
    $contract = OwnersTestHelper::contract($property, OwnersTestHelper::owner($property), $rooms[0]);
    $rooms[1]->forceFill(['archived_at' => now()])->save();
    $foreign = OwnersTestHelper::world(2)['property'];
    PropertyCost::factory()->for($foreign)->create(['amount' => '500.00']);
    PropertyCost::factory()->for($property)->create(['amount' => '100.00']);

    $context = allocate($property);

    expect(ownerCents($context, $contract->id))->toBe('10000')->and($context->costCents)->toHaveCount(1);
});

test('a property with no cost needs no pool and gives an empty context', function () {
    ['property' => $property] = OwnersTestHelper::world(1);

    expect(allocate($property)->costCents)->toBe([]);
});

test('the allocation code never touches floats', function () {
    foreach (['CostAllocator', 'LargestRemainder', 'MonthContext', 'CostShare'] as $class) {
        $source = (string) file_get_contents(app_path('Services/Owners/'.$class.'.php'));

        expect($source)->not->toMatch('/\(float\)|floatval|\bfloat\b|round\(|number_format|\d\.\d/');
    }
});

test('the context is read with the same number of queries whatever the number of owners', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(6);
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);
    OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'O0'), $rooms[0]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-04');
    allocate($property);

    DB::flushQueryLog();
    DB::enableQueryLog();
    allocate($property);
    $small = count(DB::getQueryLog());

    foreach ([1, 2, 3, 4, 5] as $index) {
        OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'O'.$index), $rooms[$index]);
        OwnersTestHelper::night($property, $rooms[$index], '2026-03-06', '2026-03-08');
    }

    DB::flushQueryLog();
    allocate($property);
    $large = count(DB::getQueryLog());

    expect($large)->toBe($small)->and($small)->toBeLessThanOrEqual(5);
});
