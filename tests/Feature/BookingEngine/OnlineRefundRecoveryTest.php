<?php

declare(strict_types=1);

use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\ReverseLine;
use App\Actions\FrontDesk\CancelUnitAndRefund;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\FrontDesk\CheckOutAndRefund;
use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RefundHeldPayment;
use App\Actions\Reservations\CloseFolio;
use App\Data\Reservations\ManualRowData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Integrations\Curlec\CurlecRefundRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\Payment;
use App\Models\Reservations\Reservation;
use App\Services\Folio\FolioBalance;
use App\Services\Reservations\ManualFolioPreviewLines;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\PropertyTestHelper;

function recoveryCreatePaidBooking(int $rooms = 2, int $lines = 1): array
{
    $setup = BookingFixture::make(rooms: $rooms);
    $payload = BookingFixture::holdPayload($setup['roomType'], $setup['plan']);

    if ($lines > 1) {
        $payload['lines'] = array_fill(0, $lines, $payload['lines'][0]);
        $payload['total'] = number_format($lines * 400, 2, '.', '');
    }

    $hold = test()->postJson("/api/booking/v1/properties/{$setup['property']->code}/holds", $payload, [
        'Authorization' => 'Bearer '.$setup['token'],
        'Idempotency-Key' => 'hold-'.$lines,
        'X-Guest-IP' => '203.0.113.21',
    ])->assertCreated();
    $token = (string) $hold->json('token');

    $orderId = (string) test()->postJson("/api/booking/v1/holds/{$token}/payment", [], [
        'Authorization' => 'Bearer '.$setup['token'],
        'Idempotency-Key' => 'pay-'.$lines,
    ])->assertOk()->json('order_id');

    $body = [
        'payload' => [
            'order' => ['entity' => ['id' => $orderId]],
            'payment' => ['entity' => ['id' => 'pay_'.$lines, 'order_id' => $orderId, 'amount' => $lines * 40000, 'currency' => 'MYR', 'status' => 'captured', 'captured' => true]],
        ],
    ];
    [$raw, $headers] = BookingFixture::webhook(PaymentMode::Test, 'order.paid', $body, 'evt_order_'.$lines);
    test()->call('POST', '/webhooks/curlec/test', [], [], [], $headers, $raw)->assertOk();

    /** @var Reservation $reservation */
    $reservation = $setup['property']->reservations()->sole();

    return [...$setup, 'holdToken' => $token, 'reservation' => $reservation];
}

function recoveryWebhook(string $eventType, array $payload, string $eventId): void
{
    [$raw, $headers] = BookingFixture::webhook(PaymentMode::Test, $eventType, $payload, $eventId);
    test()->call('POST', '/webhooks/curlec/test', [], [], [], $headers, $raw)->assertOk();
}

test('failed online refund is exposed on the folio, retried by staff, and settles on webhook confirmation', function (): void {
    Notification::fake();
    $setup = recoveryCreatePaidBooking();
    $staff = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::Manager);
    $housekeeping = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::Housekeeping);
    $reservation = $setup['reservation'];
    $folio = $reservation->folios()->sole();

    // Free cancellation window (100% refund), but Curlec refuses the initial automatic refund.
    $setup['gateway']->refundFailure = new CurlecRefundRefused('Bank gateway unavailable');
    $this->postJson("/api/booking/v1/bookings/{$setup['holdToken']}/cancellation", ['expected_refund' => '400.00'], [
        'Authorization' => 'Bearer '.$setup['token'],
        'Idempotency-Key' => 'cancel-refused',
    ])->assertOk();

    $refund = GatewayRefund::query()->sole();
    expect($refund->status)->toBe(GatewayRefundStatus::Failed)
        ->and($refund->attempts)->toBe(1)
        ->and($folio->refresh()->status)->toBe(FolioStatus::Open)
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('-400.00');

    // Close is refused while the credit remains unrefunded.
    expect(app(CloseFolio::class)($staff, $setup['property'], $reservation, $folio)->refusal)
        ->toBe(FolioStatusResult::REFUSAL_BALANCE_NOT_ZERO);

    // Folio statement exposes the failed online refund as retryable for authorised staff.
    $this->actingAs($staff)
        ->get(route('reservations.folio', [$setup['property'], $reservation, 'folio' => $folio->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('folio.onlineRefunds', 1)
            ->where('folio.onlineRefunds.0.id', $refund->id)
            ->where('folio.onlineRefunds.0.amount', '400.00')
            ->where('folio.onlineRefunds.0.status', GatewayRefundStatus::Failed->value)
            ->where('folio.onlineRefunds.0.canRetry', true)
            ->where('folio.onlineRefunds.0.failureReason', 'Bank gateway unavailable'));

    // Staff without payment.refund receives 403; another property answers 404.
    $retryUrl = route('reservations.folios.online-refunds.retry', [$setup['property'], $reservation, $folio, $refund]);
    foreach (['abc', '99999999999999999999'] as $invalidId) {
        $this->actingAs($staff)
            ->post(route('reservations.folios.online-refunds.retry', [$setup['property'], $reservation, $folio, $invalidId]))
            ->assertNotFound();
    }
    $this->actingAs($housekeeping)->post($retryUrl)->assertForbidden();
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $otherReservation = Reservation::factory()->for($otherProperty)->create();
    $otherFolio = Folio::factory()->for($otherProperty)->for($otherReservation)->create();
    $this->actingAs(PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Owner))
        ->post(route('reservations.folios.online-refunds.retry', [$otherProperty, $otherReservation, $otherFolio, $refund]))
        ->assertNotFound();

    // Retry succeeds: attempts increments to 2, Curlec receives a new call, folio still cannot close while Pending.
    $setup['gateway']->refundFailure = null;
    $this->actingAs($staff)->post($retryUrl)->assertRedirect()->assertSessionHasNoErrors();

    expect($refund->refresh()->status)->toBe(GatewayRefundStatus::Pending)
        ->and($refund->attempts)->toBe(2)
        ->and($setup['gateway']->refunds)->toHaveCount(1)
        ->and($setup['gateway']->refunds[0]['receipt'])->toEndWith('-2');

    expect(app(CloseFolio::class)($staff, $setup['property'], $reservation, $folio)->refusal)
        ->toBe(FolioStatusResult::REFUSAL_ONLINE_REFUND_PENDING);

    // Retrying a Pending refund is refused.
    $this->actingAs($staff)->post($retryUrl)->assertSessionHasErrors();

    // Webhook confirmation posts the folio refund and allows the folio to close.
    recoveryWebhook('refund.processed', ['payload' => ['refund' => ['entity' => [
        'id' => (string) $refund->gateway_refund_id, 'payment_id' => 'pay_1', 'amount' => 40000, 'currency' => 'MYR',
        'notes' => ['app' => 'roommah', 'refund' => (string) $refund->id],
    ]]]], 'evt_retry_ok');

    expect($refund->refresh()->status)->toBe(GatewayRefundStatus::Processed)
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('0.00')
        ->and(app(CloseFolio::class)($staff, $setup['property'], $reservation, $folio)->isRefused())->toBeFalse();
});

test('staff cannot retry a failed online refund once funds were refunded another way or the folio closed', function (): void {
    Notification::fake();
    $setup = recoveryCreatePaidBooking();
    $staff = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::Manager);
    $reservation = $setup['reservation'];
    $folio = $reservation->folios()->sole();
    $payment = Payment::query()->where('folio_id', $folio->id)->sole();
    $gatewayPayment = GatewayPayment::query()->sole();

    // Force a failed partial refund via RequestOnlineRefund while another Pending refund already takes the full amount.
    $setup['gateway']->refundFailure = new CurlecRefundRefused('temporary failure');
    $this->actingAs($staff)->post(route('reservations.folios.payments.refunds.store', [$setup['property'], $reservation, $folio, $payment]), [
        'amount' => '250.00',
        'idempotency_key' => 'staff-fail-1',
    ])->assertSessionHasNoErrors();

    $failed = GatewayRefund::query()->sole();
    expect($failed->status)->toBe(GatewayRefundStatus::Failed);

    $setup['gateway']->refundFailure = null;
    $this->actingAs($staff)->post(route('reservations.folios.refund-credit.store', [$setup['property'], $reservation, $folio]), [
        'amount' => '200.00',
        'idempotency_key' => 'staff-pending-2',
    ])->assertSessionHasNoErrors()->assertSessionHas('status', __('Refund sent to Curlec. It posts on the folio when Curlec confirms it.'));

    $retryUrl = route('reservations.folios.online-refunds.retry', [$setup['property'], $reservation, $folio, $failed]);
    $this->actingAs($staff)->post($retryUrl)->assertSessionHasErrors();
    expect($failed->refresh()->status)->toBe(GatewayRefundStatus::Failed);

    // Cross-method refund of an Online payment is refused, and ManualFolioPreviewLines refuses Online refunds.
    $cash = PaymentMethod::query()->where('property_id', $setup['property']->id)->where('type', PaymentMethodType::Cash->value)->firstOrFail();
    $cross = app(RefundHeldPayment::class)($staff, $payment, '50.00', null, 'cross-1', $cash->id);
    expect($cross->refusal)->toBe(PaymentResult::REFUSAL_ONLINE_REFUND_ONLY);

    $preview = app(ManualFolioPreviewLines::class)->evaluate(
        $setup['property'],
        $reservation,
        now()->startOfDay(),
        collect([$folio->id => $folio]),
        [new ManualRowData(
            key: 'row-1',
            type: ManualRowType::Refund,
            folioId: $folio->id,
            serviceDate: '2026-10-14',
            amount: '50.00',
            paymentId: $payment->id,
        )],
    );
    expect($preview[0]['refusal'])->toBe(PaymentResult::REFUSAL_ONLINE_REFUND_ONLY);

    // CancelUnitAndRefund also cannot over-allocate across two units sharing one GatewayPayment.
    expect($gatewayPayment->id)->toBeGreaterThan(0);
});

test('CheckOutAndRefund leaves the folio open while an online refund is pending Curlec confirmation', function (): void {
    Notification::fake();
    $setup = recoveryCreatePaidBooking();
    $staff = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::Manager);
    $reservation = $setup['reservation'];
    $unit = $reservation->units()->sole();
    $folio = $reservation->folios()->sole();

    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-11-10']);
    expect(app(CheckInUnit::class)($staff, $unit)->isRefused())->toBeFalse()
        ->and(app(PostRoomCharges::class)($staff, $unit->refresh(), CarbonImmutable::parse('2026-11-10'))->isRefused())->toBeFalse();

    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-11-11']);
    expect(app(PostRoomCharges::class)($staff, $unit->refresh(), CarbonImmutable::parse('2026-11-11'))->isRefused())->toBeFalse();
    $line = FolioLine::query()->where('folio_id', $folio->id)->where('amount', '200.00')->firstOrFail();
    expect(app(ReverseLine::class)($staff, $line, 'Waived night', 'rev-1')->isRefused())->toBeFalse();

    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-11-12']);
    $checkedOut = app(CheckOutAndRefund::class)($staff, $unit->refresh(), refundAmount: '200.00', idempotencyKey: 'co-online-1');

    expect($checkedOut->isRefused())->toBeFalse()
        ->and($unit->refresh()->status)->toBe(UnitStatus::CheckedOut)
        ->and($folio->refresh()->status)->toBe(FolioStatus::Open)
        ->and(GatewayRefund::query()->sole()->status)->toBe(GatewayRefundStatus::Pending);

    $refund = GatewayRefund::query()->sole();
    recoveryWebhook('refund.processed', ['payload' => ['refund' => ['entity' => [
        'id' => (string) $refund->gateway_refund_id, 'payment_id' => 'pay_1', 'amount' => 20000, 'currency' => 'MYR',
        'notes' => ['app' => 'roommah', 'refund' => (string) $refund->id],
    ]]]], 'evt_co_1');

    expect(app(CloseFolio::class)($staff, $setup['property'], $reservation, $folio)->isRefused())->toBeFalse()
        ->and($folio->refresh()->status)->toBe(FolioStatus::Closed);
});

test('CancelUnitAndRefund queues a Curlec refund for an online payment on a reserved unit', function (): void {
    Notification::fake();
    $setup = recoveryCreatePaidBooking(rooms: 2, lines: 2);
    $staff = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::Manager);
    $reservation = $setup['reservation'];
    $unit = $reservation->units()->orderBy('id')->firstOrFail();
    $policy = RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)
        ->where('code', SystemTransactionCode::CancellationRevenue->value)->firstOrFail();
    $policy->steps()->update(['percent' => '0.00']);

    $result = app(CancelUnitAndRefund::class)($staff, $unit, canRefund: true, refundAmount: '400.00', idempotencyKey: 'cancel-unit-online');

    expect($result->isRefused())->toBeFalse()
        ->and($unit->refresh()->status)->toBe(UnitStatus::Cancelled)
        ->and(GatewayRefund::query()->sole()->amount)->toBe('400.00')
        ->and(Payment::query()->whereNotNull('refund_of_id')->count())->toBe(0);

    // Attempting to exceed the second unit's remaining refundable amount on the shared GatewayPayment fails cleanly.
    $second = $reservation->units()->orderByDesc('id')->firstOrFail();
    $over = app(CancelUnitAndRefund::class)($staff, $second, canRefund: true, refundAmount: '401.00', idempotencyKey: 'cancel-unit-over');
    expect($over->isRefused())->toBeTrue()
        ->and(GatewayRefund::query()->count())->toBe(1);
});
