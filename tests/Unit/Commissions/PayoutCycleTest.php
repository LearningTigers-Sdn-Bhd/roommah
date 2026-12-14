<?php

declare(strict_types=1);

use App\Services\Commissions\PayoutCycle;
use Carbon\CarbonImmutable;

it('assigns the 15th and 16th to their respective payout cycles', function (string $day, string $last, string $current, string $start): void {
    $calendar = new PayoutCycle;
    $date = CarbonImmutable::parse($day, PayoutCycle::TIME_ZONE);
    $periodEnd = $calendar->currentEndOn($date);

    expect($calendar->lastEndedOn($date)->toDateString())->toBe($last)
        ->and($periodEnd->toDateString())->toBe($current)
        ->and($calendar->startOf($periodEnd)->toDateString())->toBe($start);
})->with([
    ['2026-12-15', '2026-11-15', '2026-12-15', '2026-11-16'],
    ['2026-12-16', '2026-12-15', '2027-01-15', '2026-12-16'],
]);

it('pays on the first weekday of the month after cutoff', function (string $cutoff, string $payout): void {
    $date = CarbonImmutable::parse($cutoff, PayoutCycle::TIME_ZONE);

    expect((new PayoutCycle)->payoutDate($date)->toDateString())->toBe($payout);
})->with([
    ['2026-07-15', '2026-08-03'],
    ['2026-10-15', '2026-11-02'],
    ['2026-11-15', '2026-12-01'],
]);
