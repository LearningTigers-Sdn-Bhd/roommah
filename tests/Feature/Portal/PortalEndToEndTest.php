<?php

declare(strict_types=1);

use App\Actions\CityLedger\AutoAllocateArPayment;
use App\Actions\CityLedger\RecordArPayment;
use App\Actions\CityLedger\SettleToCityLedger;
use App\Data\CityLedger\NewArPaymentData;
use App\Enums\Reservations\BookingSourceType;
use App\Models\Folio\Folio;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Services\CityLedger\AgingReport;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\StatementBuilder;
use Carbon\CarbonImmutable;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PortalTestHelper;

test('an invited company user books on credit, is invoiced, pays and reconciles', function (): void {
    $setup = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $setup['property'];
    $owner = CityLedgerTestHelper::owner($property);
    $company = CityLedgerTestHelper::company($property, ['direct_bill_enabled' => true, 'credit_limit' => '5000.00']);
    $ratePlan = $setup['ratePlan'];
    $ratePlan->update(['company_access' => 'all', 'company_in_portal' => true, 'company_at_desk' => true]);
    BookingSource::factory()->for($property)->create([
        'name' => 'Company',
        'type' => BookingSourceType::Company,
        'is_system' => true,
    ]);

    $user = PortalTestHelper::companyUser($property, $company);

    $this->actingAs($user)->post(route('portal.bookings.store', ['property' => $property]), [
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-12',
        'expected_total' => '400.00',
        'external_reference' => 'BT-1',
        'lines' => [[
            'room_type_id' => $setup['roomType']->id,
            'rate_plan_id' => $ratePlan->id,
            'adults' => 2,
            'guests' => [['full_name' => 'Tan Wei Ming']],
        ]],
    ])->assertSessionHasNoErrors();

    $reservation = Reservation::query()->where('company_id', $company->id)->sole();
    $folio = Folio::query()
        ->where('reservation_id', $reservation->id)
        ->where('type', 'master')
        ->sole();
    foreach ($reservation->units()->with('nights')->get() as $unit) {
        foreach ($unit->nights as $night) {
            CityLedgerTestHelper::postLine($folio, (string) $night->amount, 'Room', 'night:'.$night->id);
        }
    }

    $settled = app(SettleToCityLedger::class)($owner, $folio);
    expect($settled->isRefused())->toBeFalse();

    $invoice = $settled->invoice;
    expect($invoice)->not->toBeNull();

    $method = CityLedgerTestHelper::bankMethod($property);
    $payment = app(RecordArPayment::class)($owner, $company, new NewArPaymentData(
        $method->id,
        '250.00',
        null,
        'MBB-1',
        null,
        'e2e-key-1',
    ))->payment;

    app(AutoAllocateArPayment::class)($owner, $payment);

    $monthly = app(StatementBuilder::class)->build($company, CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-30'));
    $aging = app(AgingReport::class)->build($property, CarbonImmutable::parse('2026-06-30'));

    expect($monthly->closingBalance)->toBe('150.00')
        ->and(app(ArInvoiceBalance::class)->forInvoice($invoice->refresh()))->toBe('150.00')
        ->and($aging->totals->total)->toBe('150.00');

    // Portal documents: the invoice and receipt download for the company, another company gets 404.
    $this->actingAs($user)->get(route('portal.invoices.pdf', ['property' => $property, 'invoice' => $invoice->id]))->assertOk();
    $this->actingAs($user)->get(route('portal.payments.receipt', ['property' => $property, 'payment' => $payment->id]))->assertOk();
    $this->actingAs($user)->get(route('portal.statements', ['property' => $property]))->assertOk();

    $other = CityLedgerTestHelper::company($property, ['name' => 'Other Co']);
    $otherUser = PortalTestHelper::companyUser($property, $other);
    $this->actingAs($otherUser)->get(route('portal.invoices.pdf', ['property' => $property, 'invoice' => $invoice->id]))->assertNotFound();
});
