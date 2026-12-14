<?php

declare(strict_types=1);

use App\Actions\BookingEngine\ProcessCurlecEvent;
use App\Enums\Payments\PaymentMode;
use App\Features\SelfCheckIn;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Integrations\Curlec\HttpCurlecGateway;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Payments\GatewayEvent;
use App\Models\Payments\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\FrontDeskTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Notification::fake();
    $fixture = BookingFixture::make();
    $property = $fixture['property'];
    $property->settings()->update(['security_deposit_amount' => '25.00']);
    Feature::for($property)->activate(SelfCheckIn::class);
    $stay = FrontDeskTestHelper::createOvernightUnit($property, $fixture['roomType'], $fixture['plan'], $fixture['source'], '2026-10-14', '2026-10-16');
    $stay['guest']->update(['email' => 'settlement@example.test']);
    $this->getJson(route('self-check-in.bill', $property))->assertNotFound();
    $this->postJson(route('self-check-in.access', $property), ['short_code' => $stay['reservation']->short_code, 'email' => 'settlement@example.test'])->assertOk();
    $start = route('self-check-in.payment.start', $property);
    $this->postJson($start, ['amount' => 1])->assertOk()->assertJsonPath('amount', 2500)->assertJsonPath('testMode', true);
    $this->fixture = $fixture;
    $this->start = $start;
});

it('settles a scoped stay only from matching captured evidence, once across callbacks', function (): void {
    $fixture = $this->fixture;
    $property = $fixture['property'];
    $start = $this->start;
    $this->postJson($start)->assertOk()->assertJsonPath('orderId', 'order_1');
    expect($fixture['gateway']->orders)->toHaveCount(1);
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload('order_1', amount: 1))->assertOk();
    expect(Payment::query()->count())->toBe(0);
    $capture = paidOrderPayload('order_1', amount: 2500);
    $fixture['gateway']->captures['test:pay_1'] = $capture['payload']['payment']['entity'];
    $this->postJson(route('self-check-in.payment.confirm', $property), ['order_id' => 'order_1', 'payment_id' => 'pay_1', 'signature' => str_repeat('a', 64)])
        ->assertOk()->assertJsonPath('paid', true);
    paymentWebhook(PaymentMode::Test, 'order.paid', $capture)->assertOk();
    expect(Payment::query()->sole()->amount)->toBe('25.00');
});

it('refuses online stay payments in non-MYR currencies even when an order exists', function (): void {
    $this->fixture['property']->settings()->update(['currency' => 'SGD']);

    $response = $this->postJson($this->start)->assertConflict()->assertJsonPath('error.code', 'payment_unavailable');
    expect($response->getContent())->toContain('Pay at the property instead.')
        ->and($this->fixture['gateway']->orders)->toHaveCount(1);
});

it('recovers a captured order before offering another checkout when both callbacks were lost', function (): void {
    $fixture = $this->fixture;
    $start = $this->start;
    $capture = paidOrderPayload('order_1', amount: 2500);
    $fixture['gateway']->captures['test:pay_1'] = $capture['payload']['payment']['entity'];
    $this->postJson($start)->assertConflict()->assertJsonPath('error.code', 'nothing_due');
    expect(Payment::query()->sole()->amount)->toBe('25.00');
    paymentWebhook(PaymentMode::Test, 'order.paid', $capture)->assertOk();
    expect(Payment::query()->count())->toBe(1);
    expect($fixture['gateway']->orders)->toHaveCount(1);
});

it('does not offer another charge while a closed date prevented ledger posting', function (): void {
    $dates = BusinessDate::query()->where('property_id', $this->fixture['property']->id);
    $dates->update(['status' => 'closed']);
    $payload = paidOrderPayload('order_1', amount: 2500);
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();
    expect(Payment::query()->count())->toBe(0);
    $dates->update(['status' => 'open']);
    $this->postJson($this->start)->assertConflict()->assertJsonPath('error.code', 'payment_pending');
    expect($this->fixture['gateway']->orders)->toHaveCount(1);
    $event = GatewayEvent::query()->sole();
    expect($event->processed_at)->toBeNull();
    expect(app(ProcessCurlecEvent::class)($event, isFirstAttempt: false))->toBeTrue();
    paymentWebhook(PaymentMode::Test, 'order.paid', $payload)->assertOk();
    expect(Payment::query()->sole()->amount)->toBe('25.00');
});

it('rejects mismatched captures and reads only the requested order from the provider', function (): void {
    $this->fixture['gateway']->captures['test:pay_1'] = paidOrderPayload('order_1', amount: 100)['payload']['payment']['entity'];
    $this->postJson($this->start)->assertConflict()->assertJsonPath('error.code', 'payment_pending');
    expect(Payment::query()->count())->toBe(0);

    config(['services.curlec.base_url' => 'https://curlec.example.test/v1']);
    $captured = paidOrderPayload('order_1', amount: 2500)['payload']['payment']['entity'];
    Http::fake(['https://curlec.example.test/v1/orders/order_1/payments' => Http::sequence()
        ->push(['items' => [$captured]])
        ->push(['items' => [['order_id' => 'other'] + $captured]])
        ->pushStatus(503)]);
    $gateway = app(HttpCurlecGateway::class);
    expect($gateway->capturedForOrder(PaymentMode::Test, 'order_1'))->toBe($captured);
    expect(fn () => $gateway->capturedForOrder(PaymentMode::Test, 'order_1'))->toThrow(CurlecRequestFailed::class);
    expect(fn () => $gateway->capturedForOrder(PaymentMode::Test, 'order_1'))->toThrow(CurlecRequestFailed::class);
});
