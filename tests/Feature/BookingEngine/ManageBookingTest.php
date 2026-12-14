<?php

declare(strict_types=1);

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\Payment;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BookingEngine\BookingFixture;

test('verified online payment can be cancelled once and refunded after Curlec confirms', function (string $businessDate, string $refund): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $order = (string) paymentStart($setup, $token)->assertOk()->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($order))->assertOk();
    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => $businessDate]);
    $policy = RoomRevenuePolicy::query()->where('property_id', $setup['property']->id)->where('code', SystemTransactionCode::CancellationRevenue->value)->firstOrFail();
    $policy->steps()->update(['percent' => '100.00']);
    $path = "/api/booking/v1/bookings/{$token}/cancellation";
    $headers = ['Authorization' => 'Bearer '.$setup['token']];

    $this->getJson($path, $headers)->assertOk()->assertJsonPath('refund', $refund);
    $this->postJson($path, ['expected_refund' => '1.00'], [...$headers, 'Idempotency-Key' => 'stale'])->assertConflict();
    $cancelHeaders = [...$headers, 'Idempotency-Key' => 'cancel'];
    $this->postJson($path, ['expected_refund' => $refund], $cancelHeaders)->assertOk()->assertJsonPath('refund', $refund);
    $this->postJson($path, ['expected_refund' => $refund], $cancelHeaders)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect(Payment::query()->whereNotNull('refund_of_id')->count())->toBe(0);

    if ($refund === '0.00') {
        expect(GatewayRefund::query()->count())->toBe(0)->and($setup['gateway']->refunds)->toBeEmpty();

        return;
    }

    $row = GatewayRefund::query()->sole();
    expect($row->status)->toBe(GatewayRefundStatus::Pending)->and($setup['gateway']->refunds)->toHaveCount(1);
    $payload = ['payload' => ['refund' => ['entity' => [
        'id' => 'rfnd_1', 'payment_id' => 'pay_1', 'amount' => $refund === '400.00' ? 40000 : 20000, 'currency' => 'MYR',
        'notes' => ['app' => 'roommah', 'refund' => (string) $row->id],
    ]]]];
    paymentWebhook(PaymentMode::Test, 'refund.processed', $payload)->assertOk();
    paymentWebhook(PaymentMode::Test, 'refund.processed', $payload, 'repeat_refund')->assertOk();

    expect($row->refresh()->status)->toBe(GatewayRefundStatus::Processed)
        ->and((string) Payment::query()->whereNotNull('refund_of_id')->sole()->amount)->toBe($refund);
})->with([
    'full' => ['2026-10-14', '400.00'],
    'partial' => ['2026-11-02', '200.00'],
    'zero' => ['2026-11-08', '0.00'],
]);

test('lookup does not distinguish invalid credentials and locks out repeat failures', function (): void {
    Notification::fake();
    $setup = BookingFixture::make();
    [, $token] = paymentPlaceHold($setup);
    $order = (string) paymentStart($setup, $token)->assertOk()->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($order))->assertOk();
    $booking = $setup['property']->reservations()->sole();
    $url = "/api/booking/v1/properties/{$setup['property']->code}/bookings/find";
    $headers = ['Authorization' => 'Bearer '.$setup['token'], 'X-Guest-IP' => '203.0.113.91'];
    $valid = ['short_code' => $booking->short_code, 'email' => 'aisyah@example.com'];

    $this->postJson($url, $valid, $headers)->assertOk()->assertJsonPath('token', $token);
    $missing = $this->postJson($url, [...$valid, 'short_code' => 'MISSING'], $headers)->assertNotFound()->json();

    for ($attempt = 0; $attempt < 9; $attempt++) {
        $this->postJson($url, [...$valid, 'email' => 'other@example.com'], $headers)->assertNotFound()->assertExactJson($missing);
    }

    $this->postJson($url, $valid, $headers)->assertTooManyRequests()->assertHeader('Retry-After');
    $this->getJson("/api/booking/v1/bookings/{$token}", $headers)->assertOk()->assertJsonPath('short_code', $booking->short_code);
});
