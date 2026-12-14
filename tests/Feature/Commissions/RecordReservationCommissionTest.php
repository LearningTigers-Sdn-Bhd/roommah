<?php

declare(strict_types=1);

use App\Actions\Commissions\RecordReservationCommission;
use App\Enums\Commissions\CommissionService;
use App\Models\Commissions\CommissionEntry;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\CommissionRateSeed;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
    CommissionRateSeed::ensure();
});

it('records a commission once however often the run repeats, and corrects it only when the base changes', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    CityLedgerTestHelper::openBusinessDate($property, '2026-12-14');
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    ReservationUnit::factory()->cancelled()->create([
        'reservation_id' => $reservation->id, 'arrival_date' => '2026-12-08', 'departure_date' => '2026-12-10',
    ]);
    PropertyCommissionPeriod::query()->create([
        'property_id' => $property->id, 'service' => 'channel_manager', 'starts_on' => '2026-12-01',
    ]);
    $record = app(RecordReservationCommission::class);
    $ledger = fn () => CommissionEntry::query()->where('reservation_id', $reservation->id);

    $record($reservation, CommissionService::ChannelManager, BigDecimal::of('200.00'), '2026-12-10');
    $record($reservation, CommissionService::ChannelManager, BigDecimal::of('200.00'), '2026-12-10');
    expect($ledger()->count())->toBe(1)
        ->and($ledger()->sole()->amount)->toBe('-6.00');

    $record($reservation, CommissionService::ChannelManager, BigDecimal::of('300.00'), '2026-12-10');
    expect($ledger()->count())->toBe(3)
        ->and(BigDecimal::of((string) $ledger()->sum('amount'))->isEqualTo('-9.00'))->toBeTrue();
});
