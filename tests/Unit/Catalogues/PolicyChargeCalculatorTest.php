<?php

declare(strict_types=1);

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Services\Catalogues\CancellationSteps;
use App\Services\Catalogues\PolicyChargeCalculator;
use App\Services\Catalogues\PolicyChargeInput;
use App\Services\Catalogues\PolicyChargeNight;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

function makePolicy(array $attributes, array $steps = []): RoomRevenuePolicy
{
    $policy = new RoomRevenuePolicy([
        'code' => SystemTransactionCode::NoShowRevenue,
        'charge_mode' => PolicyChargeMode::Free,
        'amount' => null,
        'percent' => null,
        'percent_basis' => null,
        'applies_to' => PolicyScope::FirstNight,
        'own_taxes' => false,
        'text_en' => 'Policy',
        'text_ms' => 'Polisi',
        ...$attributes,
    ]);

    $policy->setRelation('steps', collect($steps)->map(
        static fn (array $step): RoomRevenuePolicyStep => new RoomRevenuePolicyStep($step),
    ));

    return $policy;
}

/**
 * @param  list<string>  $amounts
 * @return list<PolicyChargeNight>
 */
function makeNights(array $amounts, string $currency = 'MYR', string $startDate = '2026-12-15'): array
{
    $start = CarbonImmutable::parse($startDate);

    return array_values(array_map(
        static fn (string $amount, int $index): PolicyChargeNight => new PolicyChargeNight(
            date: $start->addDays($index),
            amount: Money::of($amount, $currency),
        ),
        $amounts,
        array_keys($amounts),
    ));
}

test('free policy charges nothing', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $policy = makePolicy(['charge_mode' => PolicyChargeMode::Free]);
    $result = $calculator->calculate($policy, new PolicyChargeInput(makeNights(['100.00', '120.00'])));

    expect((string) $result->amount->getAmount())->toBe('0.00')
        ->and($result->withinFreeWindow)->toBeFalse();
});

test('percentage policy covers first night, whole stay, unused nights and last night', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $nights = makeNights(['100.00', '150.00', '200.00']);

    $firstNight = makePolicy([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::FirstNight,
    ]);
    expect((string) $calculator->calculate($firstNight, new PolicyChargeInput($nights))->amount->getAmount())
        ->toBe('50.00');

    $wholeStay = makePolicy([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::WholeStay,
    ]);
    expect((string) $calculator->calculate($wholeStay, new PolicyChargeInput($nights))->amount->getAmount())
        ->toBe('225.00');

    $unused = makePolicy([
        'code' => SystemTransactionCode::EarlyDepartureRevenue,
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::UnusedNights,
    ]);
    expect((string) $calculator->calculate($unused, new PolicyChargeInput(
        bookedNights: $nights,
        newDeparture: CarbonImmutable::parse('2026-12-16'),
    ))->amount->getAmount())->toBe('175.00');

    $lastNight = makePolicy([
        'code' => SystemTransactionCode::LateCheckoutRevenue,
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::OneCharge,
    ]);
    expect((string) $calculator->calculate($lastNight, new PolicyChargeInput($nights))->amount->getAmount())
        ->toBe('100.00');
});

test('fixed amount charges once, and unused nights with no unused nights charges nothing', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $nights = makeNights(['100.00', '150.00', '200.00']);

    $fixed = makePolicy([
        'charge_mode' => PolicyChargeMode::FixedAmount,
        'amount' => '75.00',
        'applies_to' => PolicyScope::WholeStay,
    ]);
    expect((string) $calculator->calculate($fixed, new PolicyChargeInput($nights))->amount->getAmount())
        ->toBe('75.00');

    $earlyFixed = makePolicy([
        'code' => SystemTransactionCode::EarlyDepartureRevenue,
        'charge_mode' => PolicyChargeMode::FixedAmount,
        'amount' => '75.00',
        'applies_to' => PolicyScope::UnusedNights,
    ]);
    expect((string) $calculator->calculate($earlyFixed, new PolicyChargeInput(
        bookedNights: $nights,
        newDeparture: CarbonImmutable::parse('2026-12-18'),
    ))->amount->getAmount())->toBe('0.00');
});

test('unused nights without a new departure date throws', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $policy = makePolicy([
        'code' => SystemTransactionCode::EarlyDepartureRevenue,
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '100.00',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::UnusedNights,
    ]);

    expect(fn () => $calculator->calculate($policy, new PolicyChargeInput(makeNights(['100.00']))))
        ->toThrow(InvalidArgumentException::class);
});

test('current rate basis uses the supplied current rate and falls back to booked rate when null', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $nights = makeNights(['100.00', '100.00']);
    $policy = makePolicy([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::CurrentRate,
        'applies_to' => PolicyScope::WholeStay,
    ]);

    $withCurrent = $calculator->calculate($policy, new PolicyChargeInput(
        bookedNights: $nights,
        currentRate: Money::of('260.00', 'MYR'),
    ));
    expect((string) $withCurrent->amount->getAmount())->toBe('130.00');

    $fallback = $calculator->calculate($policy, new PolicyChargeInput(
        bookedNights: $nights,
        currentRate: null,
    ));
    expect((string) $fallback->amount->getAmount())->toBe('100.00');
});

test('percentage uses estatell two-step half-up rounding', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $policy = makePolicy([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::FirstNight,
    ]);

    // 100.01 * 50 = 5000.50 -> / 100 = 50.005 -> HalfUp -> 50.01
    expect((string) $calculator->calculate($policy, new PolicyChargeInput(makeNights(['100.01'])))->amount->getAmount())
        ->toBe('50.01');

    // Two-step HalfUp: 33.33 * 33.33 = 1110.8889 -> HalfUp 1110.89 -> / 100 = 11.1089 -> HalfUp 11.11
    $third = makePolicy([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent' => '33.33',
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::FirstNight,
    ]);
    expect((string) $calculator->calculate($third, new PolicyChargeInput(makeNights(['33.33'])))->amount->getAmount())
        ->toBe('11.11');
});

test('cancellation steps pick the highest reached threshold and fall back to the last step', function () {
    $calculator = new PolicyChargeCalculator(new CancellationSteps);
    $nights = makeNights(['100.00', '100.00', '100.00']);
    $policy = makePolicy(
        [
            'code' => SystemTransactionCode::CancellationRevenue,
            'charge_mode' => PolicyChargeMode::Percentage,
            'percent_basis' => PolicyRateBasis::BookedRate,
            'applies_to' => PolicyScope::WholeStay,
        ],
        [
            ['days_before' => 30, 'amount' => null, 'percent' => '30.00'],
            ['days_before' => 15, 'amount' => null, 'percent' => '50.00'],
            ['days_before' => 1, 'amount' => null, 'percent' => '75.00'],
        ],
    );

    $expected = [
        40 => '90.00',
        30 => '90.00',
        20 => '150.00',
        15 => '150.00',
        5 => '225.00',
        1 => '225.00',
        0 => '225.00',
    ];

    foreach ($expected as $days => $amount) {
        $result = $calculator->calculate($policy, new PolicyChargeInput($nights, daysBeforeArrival: $days));
        expect((string) $result->amount->getAmount())->toBe($amount)
            ->and($result->withinFreeWindow)->toBeFalse();
    }
});

test('a zero cancellation step marks the charge as within the free window', function () {
    $stepsHelper = new CancellationSteps;
    $calculator = new PolicyChargeCalculator($stepsHelper);
    $nights = makeNights(['100.00', '100.00', '100.00']);
    $policy = makePolicy(
        [
            'code' => SystemTransactionCode::CancellationRevenue,
            'charge_mode' => PolicyChargeMode::Percentage,
            'percent_basis' => PolicyRateBasis::BookedRate,
            'applies_to' => PolicyScope::WholeStay,
        ],
        [
            ['days_before' => 30, 'amount' => null, 'percent' => '0.00'],
            ['days_before' => 0, 'amount' => null, 'percent' => '50.00'],
        ],
    );

    $at30 = $calculator->calculate($policy, new PolicyChargeInput($nights, daysBeforeArrival: 30));
    expect((string) $at30->amount->getAmount())->toBe('0.00')
        ->and($at30->withinFreeWindow)->toBeTrue();

    $at29 = $calculator->calculate($policy, new PolicyChargeInput($nights, daysBeforeArrival: 29));
    expect((string) $at29->amount->getAmount())->toBe('150.00')
        ->and($at29->withinFreeWindow)->toBeFalse();

    expect($stepsHelper->freeUntilDays($stepsHelper->of($policy)))->toBe(30);
});
