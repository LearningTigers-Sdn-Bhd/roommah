<?php

declare(strict_types=1);

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Events\EventStatus;
use App\Enums\Folio\FolioStatus;
use App\Features\Facilities;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\Reservation;
use App\Services\Folio\FolioBalance;
use App\Services\Payments\PaymentReceiptBuilder;
use App\Services\Reservations\FolioInvoiceBuilder;
use Laravel\Pennant\Feature;
use Tests\Support\EventsTestHelper;
use Tests\Support\PropertyTestHelper;

function eventFolioCtx(array $eventAttributes = []): array
{
    $ctx = EventsTestHelper::setup();
    $event = EventsTestHelper::event($ctx['property'], $eventAttributes);
    $item = ChargeItem::factory()->create([
        'property_id' => $ctx['property']->id, 'name' => 'Banquet', 'default_amount' => '100.00', 'allow_override' => true,
    ]);

    return [...$ctx, 'event' => $event, 'folio' => EventsTestHelper::folioOf($event), 'item' => $item,
        'cash' => PaymentMethod::query()->where('property_id', $ctx['property']->id)->where('type', PaymentMethodType::Cash->value)->where('active', true)->firstOrFail(),
        'base' => "/p/{$ctx['property']->code}/events/{$event->id}"];
}

function postEventCharge(array $ctx, array $overrides = [], ?string $as = 'owner')
{
    return test()->actingAs($ctx[$as])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/charges", [
        'charge_item_id' => $ctx['item']->id, 'quantity' => 1, 'amount' => '100.00', 'idempotency_key' => 'c-1', ...$overrides,
    ]);
}

function payEventFolio(array $ctx, string $amount, string $key = 'p-1')
{
    return test()->actingAs($ctx['owner'])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/payments", [
        'payment_method_id' => $ctx['cash']->id, 'purpose' => 'settlement', 'amount' => $amount, 'idempotency_key' => $key,
    ]);
}

test('a charge and a payment on an event folio give a calculated balance, and a repeated key posts once', function () {
    $ctx = eventFolioCtx();

    postEventCharge($ctx)->assertSessionHasNoErrors();
    postEventCharge($ctx)->assertSessionHasNoErrors();
    $charge = FolioLine::query()->where('folio_id', $ctx['folio']->id)->whereNull('parent_line_id')->sole();
    expect($charge->amount)->toBe('100.00')->and($charge->posting_date->toDateString())->toBe('2026-12-14');

    $balance = app(FolioBalance::class)->forFolio($ctx['folio']);
    expect($balance)->toBe((string) FolioLine::query()->where('folio_id', $ctx['folio']->id)->sum('amount') ?: '0.00');

    payEventFolio($ctx, '40.00')->assertSessionHasNoErrors();
    payEventFolio($ctx, '40.00')->assertSessionHasNoErrors();
    $payment = Payment::query()->where('folio_id', $ctx['folio']->id)->sole();
    expect($payment->receipt_number)->not->toBeNull()
        ->and(app(FolioBalance::class)->forFolio($ctx['folio']))->toBe(bcsub($balance, '40.00', 2));
});

test('a charge reverses once and the second reversal is refused', function () {
    $ctx = eventFolioCtx();
    postEventCharge($ctx)->assertSessionHasNoErrors();
    $line = FolioLine::query()->where('folio_id', $ctx['folio']->id)->whereNull('parent_line_id')->sole();
    $url = "{$ctx['base']}/folios/{$ctx['folio']->id}/lines/{$line->id}/reversal";

    $this->actingAs($ctx['owner'])->post($url)->assertSessionHasNoErrors();
    $this->actingAs($ctx['owner'])->post($url)->assertSessionHasErrors('folio');

    expect(FolioLine::query()->where('reversal_of_id', $line->id)->count())->toBe(1)
        ->and(app(FolioBalance::class)->forFolio($ctx['folio']))->toBe('0.00');
});

test('closing the event folio completes the event and reopening confirms it again', function () {
    $ctx = eventFolioCtx();
    postEventCharge($ctx);
    $this->actingAs($ctx['owner'])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/close")->assertSessionHasErrors('folio');
    expect($ctx['event']->refresh()->status)->toBe(EventStatus::Confirmed);

    payEventFolio($ctx, app(FolioBalance::class)->forFolio($ctx['folio']));
    $this->actingAs($ctx['owner'])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/close")->assertSessionHasNoErrors();
    $folio = $ctx['folio']->refresh();
    expect($folio->status)->toBe(FolioStatus::Closed)->and($folio->invoice_number)->not->toBeNull()
        ->and($ctx['event']->refresh()->status)->toBe(EventStatus::Completed);

    postEventCharge($ctx, ['idempotency_key' => 'c-2'])->assertSessionHasErrors('folio');

    $this->actingAs($ctx['owner'])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/reopen")->assertSessionHasNoErrors();
    expect($ctx['folio']->refresh()->status)->toBe(FolioStatus::Open)
        ->and($ctx['event']->refresh()->status)->toBe(EventStatus::Confirmed);
});

test('a cancelled event refuses a charge and writes nothing', function () {
    $ctx = eventFolioCtx(['status' => EventStatus::Cancelled, 'cancelled_at' => now()]);

    postEventCharge($ctx)->assertSessionHasErrors('folio');

    expect(FolioLine::query()->where('folio_id', $ctx['folio']->id)->count())->toBe(0);
});

test('an event or folio of another property or another event is 404', function () {
    $ctx = eventFolioCtx();
    $other = PropertyTestHelper::createProperty(live: true);
    $foreign = EventsTestHelper::event($other);
    $sibling = EventsTestHelper::event($ctx['property']);
    $code = $ctx['property']->code;

    $this->actingAs($ctx['owner'])->post("/p/{$code}/events/{$foreign->id}/folios/".EventsTestHelper::folioOf($foreign)->id.'/charges', [
        'charge_item_id' => $ctx['item']->id, 'quantity' => 1, 'amount' => '100.00',
    ])->assertNotFound();
    $this->actingAs($ctx['owner'])->post("/p/{$code}/events/{$ctx['event']->id}/folios/".EventsTestHelper::folioOf($sibling)->id.'/close')->assertNotFound();
    $this->actingAs($ctx['owner'])->post("/p/{$code}/events/{$ctx['event']->id}/folios/".EventsTestHelper::folioOf($foreign)->id.'/reopen')->assertNotFound();
    expect(FolioLine::query()->count())->toBe(0);
});

test('a staff member without the permission gets 403', function () {
    $ctx = eventFolioCtx();

    postEventCharge($ctx, [], 'clerk')->assertForbidden();
    $this->actingAs($ctx['clerk'])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/close")->assertForbidden();
    $this->actingAs($ctx['clerk'])->postJson("{$ctx['base']}/payments/quote", ['payment_method_id' => $ctx['cash']->id, 'amount' => '10.00'])->assertForbidden();
});

test('with the Facilities flag off the event folio routes are 404', function () {
    $ctx = eventFolioCtx();
    Feature::for($ctx['property'])->deactivate(Facilities::class);

    postEventCharge($ctx)->assertNotFound();
    expect(FolioLine::query()->count())->toBe(0);
});

test('a reservation folio route cannot reach an event folio and the event route cannot reach a reservation folio', function () {
    $ctx = eventFolioCtx();
    $reservation = Reservation::factory()->create(['property_id' => $ctx['property']->id]);
    $reservationFolio = Folio::factory()->create(['property_id' => $ctx['property']->id, 'reservation_id' => $reservation->id]);
    $code = $ctx['property']->code;

    $this->actingAs($ctx['owner'])->post("/p/{$code}/reservations/{$reservation->id}/folios/{$ctx['folio']->id}/close")->assertNotFound();
    $this->actingAs($ctx['owner'])->post("{$ctx['base']}/folios/{$reservationFolio->id}/close")->assertNotFound();
    expect($ctx['folio']->refresh()->status)->toBe(FolioStatus::Open)->and($reservationFolio->refresh()->status)->toBe(FolioStatus::Open);
});

test('the receipt and invoice of an event folio name the event, not a reservation', function () {
    $ctx = eventFolioCtx();
    postEventCharge($ctx);
    payEventFolio($ctx, app(FolioBalance::class)->forFolio($ctx['folio']));
    $payment = Payment::query()->where('folio_id', $ctx['folio']->id)->sole();

    $receipt = app(PaymentReceiptBuilder::class)->build($ctx['property'], $payment);
    expect($receipt['referenceLabel'])->toBe('Event')->and($receipt['reservationReference'])->toBe($ctx['event']->number);

    $this->actingAs($ctx['owner'])->post("{$ctx['base']}/folios/{$ctx['folio']->id}/close")->assertSessionHasNoErrors();
    $invoice = app(FolioInvoiceBuilder::class)->build($ctx['property'], null, $ctx['folio']->refresh());
    expect($invoice['reservationReference'])->toBe($ctx['event']->number)->and($invoice['chargesTotal'])->toBe('100.00');
});
