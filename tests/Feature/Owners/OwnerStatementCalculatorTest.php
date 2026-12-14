<?php

declare(strict_types=1);

use App\Enums\Reservations\UnitStatus;
use App\Models\Owners\PropertyCost;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Services\Owners\OwnerStatementCalculator;
use App\Services\Owners\StatementFigures;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\OwnersTestHelper;

function stmtFigures(UnitOwner $owner, string $month): StatementFigures
{
    return app(OwnerStatementCalculator::class)->forOwner($owner, CarbonImmutable::parse($month));
}

/**
 * The estatell worked example: ten rooms, A-1 has 10 direct and 10 Airbnb nights at RM200, RM300 of cleaning shared
 * equally, RM1,550 of utilities shared by nights (A-1 has 20 of the building's 155).
 *
 * @return array{property: Property, owner: UnitOwner}
 */
function stmtWorkedExample(): array
{
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(10);
    OwnersTestHelper::openDate($property, '2027-06-10');
    $first = null;

    foreach ($rooms as $index => $room) {
        $owner = OwnersTestHelper::owner($property, 'Owner '.$index);
        OwnersTestHelper::contract($property, $owner, $room, '2027-01-01');
        $first ??= $owner;
    }

    OwnersTestHelper::night($property, $rooms[0], '2027-05-01', '2027-05-11');
    OwnersTestHelper::night($property, $rooms[0], '2027-05-11', '2027-05-21', source: OwnersTestHelper::otaSource($property));

    foreach (range(1, 9) as $index) {
        OwnersTestHelper::night($property, $rooms[$index], '2027-05-01', '2027-05-16');
    }

    PropertyCost::factory()->for($property)->create(['name' => 'Cleaning supplies', 'amount' => '300.00', 'starts_on' => '2027-05-01']);
    PropertyCost::factory()->for($property)->monthly('2027-01-01')->byNights()->create(['name' => 'Utilities', 'amount' => '1550.00']);

    return ['property' => $property, 'owner' => $first];
}

test('the reference worked example: before OTA the owner gets RM2,639.00', function () {
    ['owner' => $owner] = stmtWorkedExample();

    $figures = stmtFigures($owner, '2027-05-01');

    expect($figures->revenue)->toBe('4000.00')->and($figures->costs)->toBe('230.00')->and($figures->net)->toBe('3770.00')
        ->and($figures->ownerAmount)->toBe('2639.00')->and($figures->operatorAmount)->toBe('1131.00')
        ->and($figures->lines[0]->nights)->toBe(20)
        ->and(array_column($figures->lines[0]->costs, 'amount'))->toBe(['30.00', '200.00']);
});

test('the reference worked example: after OTA the owner gets RM2,429.00', function () {
    ['property' => $property, 'owner' => $owner] = stmtWorkedExample();
    $property->settings()->update(['owner_revenue_base' => 'after_ota']);

    $figures = stmtFigures($owner, '2027-05-01');

    expect($figures->revenue)->toBe('3700.00')->and($figures->net)->toBe('3470.00')
        ->and($figures->ownerAmount)->toBe('2429.00')->and($figures->operatorAmount)->toBe('1041.00');
});

test('a zero commission OTA and a 100 percent commission deduct nothing and everything', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(2);
    $a = OwnersTestHelper::owner($property, 'A');
    $b = OwnersTestHelper::owner($property, 'B');
    OwnersTestHelper::contract($property, $a, $rooms[0]);
    OwnersTestHelper::contract($property, $b, $rooms[1]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-03', '100.00', source: OwnersTestHelper::otaSource($property, '0.00', 'Zero'));
    OwnersTestHelper::night($property, $rooms[1], '2026-03-02', '2026-03-03', '100.00', source: OwnersTestHelper::otaSource($property, '100.00', 'Full'));
    $property->settings()->update(['owner_revenue_base' => 'after_ota']);

    expect(stmtFigures($a, '2026-03-01')->revenue)->toBe('100.00')->and(stmtFigures($b, '2026-03-01')->revenue)->toBe('0.00');
});

test('direct bookings deduct no commission after OTA', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-04', '150.00');
    $property->settings()->update(['owner_revenue_base' => 'after_ota']);

    expect(stmtFigures($owner, '2026-03-01')->revenue)->toBe('300.00');
});

test('shares of 0, 100 and 62.5 percent split the net and the two parts always add up to it', function (string $share, string $ownerAmount, string $operatorAmount) {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0], share: $share);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-03', '3.33');

    $figures = stmtFigures($owner, '2026-03-01');

    expect($figures->ownerAmount)->toBe($ownerAmount)->and($figures->operatorAmount)->toBe($operatorAmount)
        ->and((string) BigDecimal::of($figures->ownerAmount)->plus($figures->operatorAmount))->toBe($figures->net);
})->with([
    'zero' => ['0', '0.00', '3.33'],
    'one hundred' => ['100', '3.33', '0.00'],
    'fractional' => ['62.5', '2.08', '1.25'],
]);

test('a negative net stays negative, owner plus operator still equals the net', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-03', '100.00');
    PropertyCost::factory()->for($property)->create(['amount' => '300.00']);

    $figures = stmtFigures($owner, '2026-03-01');

    expect($figures->net)->toBe('-200.00')->and($figures->ownerAmount)->toBe('-140.00')->and($figures->operatorAmount)->toBe('-60.00');
});

test('cancelled and no-show nights, unassigned nights and nights outside the month earn nothing', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-03', '100.00');
    OwnersTestHelper::night($property, $rooms[0], '2026-03-04', '2026-03-05', '100.00', UnitStatus::Cancelled);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-06', '2026-03-07', '100.00', UnitStatus::NoShow);
    OwnersTestHelper::night($property, $rooms[0], '2026-04-02', '2026-04-03', '100.00');
    $unassigned = OwnersTestHelper::night($property, $rooms[0], '2026-03-08', '2026-03-09', '100.00');
    DB::table('unit_nights')->where('reservation_unit_id', $unassigned->id)->update(['room_id' => null]);

    expect(stmtFigures($owner, '2026-03-01')->revenue)->toBe('100.00');
});

test('checked in and checked out stays count like confirmed ones', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0]);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-03', '100.00', UnitStatus::CheckedIn);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-04', '2026-03-05', '100.00', UnitStatus::CheckedOut);

    expect(stmtFigures($owner, '2026-03-01')->revenue)->toBe('200.00');
});

test('a handover splits revenue by the night and costs by the day, the last night is the old owner\'s', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(1);
    $old = OwnersTestHelper::owner($property, 'Old');
    $new = OwnersTestHelper::owner($property, 'New');
    OwnersTestHelper::contract($property, $old, $rooms[0], '2026-01-01', '2026-03-14', '70');
    OwnersTestHelper::contract($property, $new, $rooms[0], '2026-03-15', null, '90');
    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-20', '100.00');
    PropertyCost::factory()->for($property)->create(['amount' => '310.00']);

    $a = stmtFigures($old, '2026-03-01');
    $b = stmtFigures($new, '2026-03-01');

    expect($a->revenue)->toBe('500.00')->and($a->costs)->toBe('140.00')->and($a->ownerAmount)->toBe('252.00')
        ->and($b->revenue)->toBe('500.00')->and($b->costs)->toBe('170.00')->and($b->ownerAmount)->toBe('297.00')
        ->and($a->lines[0]->ownedTo->toDateString())->toBe('2026-03-14')
        ->and($b->lines[0]->ownedFrom->toDateString())->toBe('2026-03-15');
});

test('an ownership that starts mid month carries only its days and an owner of several rooms gets one line each', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(2);
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-03-16');
    OwnersTestHelper::contract($property, $owner, $rooms[1], '2026-01-01');
    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-18', '100.00');
    PropertyCost::factory()->for($property)->create(['amount' => '620.00']);

    $figures = stmtFigures($owner, '2026-03-01');

    // Lines follow the start date: room A-2 (held all of March) first, then A-1 (held from 16 March).
    // A-1: nights of 16 and 17 March only. Costs: 310.00 x 16/31 days held.
    expect($figures->lines)->toHaveCount(2)
        ->and($figures->lines[0]->roomNumber)->toBe('A-2')->and($figures->lines[0]->costsTotal)->toBe('310.00')
        ->and($figures->lines[1]->roomNumber)->toBe('A-1')->and($figures->lines[1]->nights)->toBe(2)->and($figures->lines[1]->costsTotal)->toBe('160.00')
        ->and($figures->costs)->toBe('470.00');
});

test('the totals are the sums of the rounded lines, never recalculated', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $owner = OwnersTestHelper::owner($property);
    foreach ($rooms as $room) {
        OwnersTestHelper::contract($property, $owner, $room, share: '33.33');
        OwnersTestHelper::night($property, $room, '2026-03-02', '2026-03-03', '10.01');
    }
    PropertyCost::factory()->for($property)->create(['amount' => '100.00']);

    $figures = stmtFigures($owner, '2026-03-01');
    $sum = fn (string $field) => (string) array_reduce($figures->lines, fn (BigDecimal $carry, $line) => $carry->plus($line->{$field}), BigDecimal::of('0.00'));

    expect($figures->revenue)->toBe($sum('revenue'))->and($figures->costs)->toBe($sum('costsTotal'))->and($figures->ownerAmount)->toBe($sum('ownerAmount'))
        ->and((string) BigDecimal::of($figures->ownerAmount)->plus($figures->operatorAmount))->toBe($figures->net);
});

test('an owner calculated alone equals the same owner calculated in a batch', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(3);
    $owners = [];
    foreach ($rooms as $index => $room) {
        $owners[] = OwnersTestHelper::owner($property, 'O'.$index);
        OwnersTestHelper::contract($property, $owners[$index], $room, share: (string) (50 + $index * 7));
        OwnersTestHelper::night($property, $room, '2026-03-02', '2026-03-'.(4 + $index), '99.99');
    }
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);
    $calculator = app(OwnerStatementCalculator::class);

    $batch = $calculator->forOwners($property->id, $owners, CarbonImmutable::parse('2026-03-01'));

    foreach ($owners as $owner) {
        expect(stmtFigures($owner, '2026-03-01')->ownerAmount)->toBe($batch[$owner->id]->ownerAmount)
            ->and(stmtFigures($owner, '2026-03-01')->costs)->toBe($batch[$owner->id]->costs);
    }
});

test('a batch of owners reads the same number of queries as a few', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world(6);
    $owners = [];
    foreach ($rooms as $index => $room) {
        $owners[] = OwnersTestHelper::owner($property, 'O'.$index);
        OwnersTestHelper::contract($property, $owners[$index], $room);
        OwnersTestHelper::night($property, $room, '2026-03-02', '2026-03-04');
    }
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);
    $calculator = app(OwnerStatementCalculator::class);
    $month = CarbonImmutable::parse('2026-03-01');
    $calculator->forOwners($property->id, $owners, $month);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $calculator->forOwners($property->id, array_slice($owners, 0, 2), $month);
    $few = count(DB::getQueryLog());
    DB::flushQueryLog();
    $calculator->forOwners($property->id, $owners, $month);

    expect(count(DB::getQueryLog()))->toBe($few);
});

test('statement arithmetic uses no floats', function () {
    foreach (['OwnerStatementCalculator', 'StatementSnapshot', 'OwnerStatementDirectory', 'OwnerStatementDetail'] as $class) {
        expect((string) file_get_contents(app_path('Services/Owners/'.$class.'.php')))->not->toMatch('/\(float\)|floatval|\bfloat\b|round\(|number_format/');
    }
});
