<?php

declare(strict_types=1);

use App\Actions\BookingEngine\ExpireBookingHolds;
use App\Actions\BookingEngine\PurgeBookingHoldGuestDetails;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Payments\PaymentMode;
use App\Events\Availability\InventoryChanged;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\Payment;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingEngine\BookingFixture;

test('an open hold consumes inventory until the exact expiry, even with cleanup delayed', function (): void {
    $setup = BookingFixture::make(rooms: 1);
    $arrival = CarbonImmutable::parse(BookingFixture::ARRIVAL);
    $departure = CarbonImmutable::parse(BookingFixture::DEPARTURE);
    $availability = app(AvailabilityService::class);
    $observed = [];
    Event::listen(InventoryChanged::class, function (InventoryChanged $event) use (&$observed): void {
        $observed[] = [$event->firstNight, $event->lastNight, DB::transactionLevel()];
    });
    $outerLevel = DB::transactionLevel();

    paymentPlaceHold($setup)[0]->assertCreated();
    expect($availability->availableForStay($setup['roomType'], $arrival, $departure))->toBe(0);
    $this->travel(20)->minutes();
    expect($availability->availableForStay($setup['roomType'], $arrival, $departure))->toBe(1)
        ->and(BookingHold::query()->sole()->status)->toBe(BookingHoldStatus::Held);

    expect(app(ExpireBookingHolds::class)())->toBe(1)
        ->and(app(ExpireBookingHolds::class)())->toBe(0)
        ->and($observed)->toBe(array_fill(0, 2, [BookingFixture::ARRIVAL, '2026-11-11', $outerLevel + 1]));
});

test('expired guest data is encrypted and purged without removing the hold', function (): void {
    $setup = BookingFixture::make();
    paymentPlaceHold($setup)[0]->assertCreated();
    $hold = BookingHold::query()->sole();
    expect($hold->getRawOriginal('guest_email'))->not->toBe('aisyah@example.com');
    $this->travel(20)->minutes();
    app(ExpireBookingHolds::class)();
    $this->travel(30)->days();

    expect(app(PurgeBookingHoldGuestDetails::class)())->toBe(1)
        ->and(app(PurgeBookingHoldGuestDetails::class)())->toBe(0)
        ->and($hold->refresh()->guest_email)->toBeNull()
        ->and($hold->status)->toBe(BookingHoldStatus::Expired);
});

test('the browser return only reports verification, regardless of webhook order', function (bool $webhookFirst): void {
    Notification::fake();
    $setup = BookingFixture::make(rooms: 1);
    [, $token] = paymentPlaceHold($setup);
    $orderId = (string) paymentStart($setup, $token)->assertOk()->json('order_id');
    $url = "/webhooks/curlec/return/{$token}";
    $query = http_build_query(['razorpay_order_id' => $orderId, 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'signature']);
    $payload = paidOrderPayload($orderId);

    $setup['gateway']->acceptBrowserSignature = false;
    expect($this->get($url.'?'.$query)->assertStatus(303)->headers->get('Location'))->toContain('payment=failed');
    expect($this->get($url.'?razorpay_order_id[]=invalid')->assertStatus(303)->headers->get('Location'))->toContain('payment=failed');
    $setup['gateway']->acceptBrowserSignature = true;

    if ($webhookFirst) {
        paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();
    }

    expect($this->get($url.'?'.$query)->assertStatus(303)->headers->get('Location'))->toContain('payment=confirming');
    expect(Payment::query()->count())->toBe((int) $webhookFirst);
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();

    expect($setup['property']->reservations()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and(BookingHold::query()->sole()->status)->toBe(BookingHoldStatus::Confirmed);
})->with([false, true]);
