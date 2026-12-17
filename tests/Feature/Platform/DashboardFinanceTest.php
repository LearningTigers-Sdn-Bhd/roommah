<?php

declare(strict_types=1);

use App\Actions\Commissions\PostCommissionEntry;
use App\Actions\Commissions\ReverseCommissionEntry;
use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\CommissionService;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

test('a forced dashboard reload cannot reveal finance to a restricted admin', function (): void {
    config(['platform.require_admin_two_factor' => true]);
    $url = route('admin.dashboard');
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $page) => $page
        ->missing('finance')->reload(fn (Assert $data) => $data->missing('finance'), only: 'finance'));

    config(['platform.require_admin_two_factor' => false]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->missing('finance')
        ->loadDeferredProps('finance', fn (Assert $data) => $data->has('finance', 0)));
});

test('monthly dashboard commissions follow ledger due dates, signed reversals and payout currency', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-30 16:05:00', 'UTC'));
    $post = app(PostCommissionEntry::class);
    foreach (['MYR', 'SGD'] as $currency) {
        $property = PropertyTestHelper::createProperty(live: true);
        $property->settings()->update(['currency' => $currency]);
        CityLedgerTestHelper::openBusinessDate($property, '2026-10-01');
        $reservation = Reservation::factory()->for($property)->create();
        $fee = static fn (string $value, CommissionService $service, string $day) => $post($property, new CommissionEntryInputData(
            CommissionEntryType::Commission, Money::of($value, $currency), reservationId: $reservation->id,
            service: $service, baseAmount: '100.00', rate: '3.00', idempotencyKey: $service->value.':'.$day,
            dueDate: CarbonImmutable::parse($day),
        ));
        $fee('-3.00', CommissionService::BookingEngine, '2026-10-01');
        if ($currency === 'MYR') {
            $fee('-1.25', CommissionService::ChannelManager, '2026-10-05');
            $original = $fee('-5.00', CommissionService::BookingEngine, '2026-09-30');
            app(ReverseCommissionEntry::class)($property, $original->id);
            $post($property, new CommissionEntryInputData(CommissionEntryType::Adjustment, Money::of('100.00', $currency), reason: 'Settlement'));
        }
    }

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->missing('finance')
            ->loadDeferredProps('finance', fn (Assert $data) => $data->missing('summary')->has('finance', 2)
                ->where('finance.0.currency', 'MYR')->where('finance.0.immediatePayable', '95.75')
                ->where('finance.0.payableOn', '2026-11-02')->missing('finance.0.cashLiability')
                ->has('finance.0.months', 6)->where('finance.0.months.0.month', '2026-05')
                ->where('finance.0.months.0.total', '0.00')->where('finance.0.months.4.total', '5.00')
                ->where('finance.0.months.5.bookingEngine', '-2.00')->where('finance.0.months.5.channelManager', '1.25')
                ->where('finance.0.months.5.total', '-0.75')->where('finance.1.currency', 'SGD')
                ->where('finance.1.months.5.total', '3.00')->where('finance.1.immediatePayable', '0.00')));
});
