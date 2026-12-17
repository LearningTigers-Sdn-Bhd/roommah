<?php

declare(strict_types=1);

use App\Enums\Commissions\PayoutVoucherStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

function payoutVoucher(Property $property, PayoutVoucherStatus $status, string $periodEnd): PayoutVoucher
{
    $signed = $status !== PayoutVoucherStatus::Draft && $status !== PayoutVoucherStatus::CarriedForward;
    $paid = $status === PayoutVoucherStatus::Paid;

    return PayoutVoucher::query()->create([
        'property_id' => $property->id,
        'number' => 'PV-'.str_replace('-', '', substr($periodEnd, 0, 7)).'-'.$property->id,
        'period_start' => CarbonImmutable::parse($periodEnd)->subMonthNoOverflow()->addDay()->toDateString(),
        'period_end' => $periodEnd,
        'due_on' => CarbonImmutable::parse($periodEnd)->addMonthNoOverflow()->startOfMonth()->addDay()->toDateString(),
        'amount' => '120.00',
        'status' => $status,
        'snapshot' => $signed ? [
            'currency' => 'MYR',
            'bank_account' => ['account_number' => '1234567890123'],
            'totals' => [['type' => 'commission', 'service' => 'booking_engine', 'amount' => '-45.00']],
        ] : null,
        'approved_by' => $signed ? User::factory()->create()->id : null,
        'approved_at' => $signed ? now() : null,
        'paid_by' => $paid ? User::factory()->create()->id : null,
        'paid_on' => $paid ? '2026-12-01' : null,
        'paid_reference' => $paid ? 'MBB-REF-1' : null,
    ]);
}

it('shows the property currency on draft vouchers and the approved currency on issued vouchers', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->settings()->update(['currency' => 'SGD']);
    $draft = payoutVoucher($property, PayoutVoucherStatus::Draft, '2026-11-15');
    $approved = payoutVoucher($property, PayoutVoucherStatus::Approved, '2026-10-15');
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    $this->get(route('admin.commissions.vouchers.show', $draft->id))
        ->assertInertia(fn (Assert $page) => $page->where('voucher.currency', 'SGD')
            ->where('adjustmentKey', fn ($key): bool => is_string($key) && Str::isUuid($key)));
    $this->get(route('admin.commissions.vouchers.show', $approved->id))
        ->assertInertia(fn (Assert $page) => $page->where('voucher.currency', 'MYR')
            ->where('voucher.period_end', '2026-10-15')
            ->missing('voucher.snapshot'));
});

/** @return array{0: Property, 1: User} */
function chargedProperty(): array
{
    $property = PropertyTestHelper::createProperty(live: true);
    PropertyCommissionPeriod::query()->create(['property_id' => $property->id, 'service' => 'booking_engine', 'starts_on' => '2026-12-01']);

    return [$property, PropertyTestHelper::addStaff($property)];
}

it('exposes the active payout range and shows navigation only when the staff page is available', function (): void {
    [$property, $owner] = chargedProperty();
    $this->actingAs($owner)->get(route('finance.payouts.index', [$property, 'filter' => ['period' => 'week', 'date' => '2026-12-15']]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.from', '2026-12-14')->where('filters.to', '2026-12-20')
            ->where('propertyFeatures.payouts', true));
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $this->actingAs($desk)->get(route('property.dashboard', $property))->assertInertia(fn (Assert $page) => $page->where('propertyFeatures.payouts', false));
    $quiet = PropertyTestHelper::createProperty(live: true);
    $this->actingAs(PropertyTestHelper::addStaff($quiet))->get(route('property.dashboard', $quiet))
        ->assertInertia(fn (Assert $page) => $page->where('propertyFeatures.payouts', false));
});

it('answers 403 without payouts.view and 404 when the page has nothing to show', function (): void {
    [$property] = chargedProperty();
    $desk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $this->actingAs($desk)->get(route('finance.payouts.index', $property))->assertForbidden();

    $quiet = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($quiet);
    $this->actingAs($owner)->get(route('finance.payouts.index', $quiet))->assertNotFound();
    $this->actingAs($owner)->get(route('finance.payouts.vouchers', $quiet))->assertNotFound();
});

it('lists only visible vouchers and answers 404 for drafts, other properties and malformed ids', function (): void {
    [$property, $owner] = chargedProperty();
    $other = PropertyTestHelper::createProperty(live: true);
    $approved = payoutVoucher($property, PayoutVoucherStatus::Approved, '2026-11-15');
    $paid = payoutVoucher($property, PayoutVoucherStatus::Paid, '2026-10-15');
    $draft = payoutVoucher($property, PayoutVoucherStatus::Draft, '2026-12-15');
    $foreign = payoutVoucher($other, PayoutVoucherStatus::Approved, '2026-11-15');

    $this->actingAs($owner)->get(route('finance.payouts.vouchers', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/payouts/vouchers')
            ->has('vouchers.data', 2)
            ->where('currency', 'MYR'));

    $this->actingAs($owner)->get(route('finance.payouts.vouchers.show', [$property, $approved]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('finance/payouts/voucher')->where('voucher.status', 'approved'));
    $this->get(route('finance.payouts.vouchers.show', [$property, $paid]))->assertOk();
    $this->get(route('finance.payouts.vouchers.show', [$property, $draft]))->assertNotFound();
    $this->get(route('finance.payouts.vouchers.show', [$property, $foreign]))->assertNotFound();
    foreach (['abc', '1e99999999', '99999999999999999999'] as $bad) {
        $this->get('/p/'.$property->code.'/finance/payouts/vouchers/'.$bad)->assertNotFound();
    }
});

it('never shows the bank account to the property', function (): void {
    [$property, $owner] = chargedProperty();
    $voucher = payoutVoucher($property, PayoutVoucherStatus::Approved, '2026-11-15');

    $content = $this->actingAs($owner)->get(route('finance.payouts.vouchers.show', [$property, $voucher]))->assertOk()->getContent();

    expect($content)->not->toContain('1234567890123');
    $this->get(route('finance.payouts.vouchers', $property))->assertInertia(fn (Assert $page) => $page
        ->where('vouchers.data.0.number', $voucher->number)->missing('vouchers.data.0.snapshot'));
});

it('keeps the payouts list at a fixed number of queries as vouchers grow', function (): void {
    [$property, $owner] = chargedProperty();
    payoutVoucher($property, PayoutVoucherStatus::Paid, '2026-10-15');
    $url = route('finance.payouts.vouchers', $property);

    $this->actingAs($owner);
    $this->get($url)->assertOk(); // warm the permission cache first
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    $small = count(DB::getQueryLog());

    foreach (range(1, 12) as $index) {
        payoutVoucher($property, PayoutVoucherStatus::Approved, sprintf('2025-%02d-15', $index));
    }
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    $large = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($large)->toBe($small);
});

it('filters the admin voucher list by status and by number or property', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->update(['name' => 'Seaview 100% Lodge']);
    $paid = payoutVoucher($property, PayoutVoucherStatus::Paid, '2026-09-15');
    payoutVoucher($property, PayoutVoucherStatus::Draft, '2026-11-15');
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    $list = fn (array $query) => $this->get(route('admin.commissions.vouchers.index', $query));

    $list(['status' => 'paid'])->assertInertia(fn (Assert $page) => $page
        ->has('vouchers.data', 1)->where('vouchers.data.0.number', $paid->number));
    $list(['search' => '100%'])->assertInertia(fn (Assert $page) => $page->has('vouchers.data', 2));
    $list(['search' => 'nothing'])->assertInertia(fn (Assert $page) => $page->has('vouchers.data', 0));
    $this->getJson(route('admin.commissions.vouchers.index', ['status' => 'nope']))->assertUnprocessable();
});
