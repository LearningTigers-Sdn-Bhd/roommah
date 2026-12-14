<?php

declare(strict_types=1);

use App\Enums\Payments\PaymentMode;
use App\Features\SelfCheckIn;
use App\Models\Payments\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\FrontDeskTestHelper;

it('settles a scoped stay only from matching captured evidence, once across callbacks', function (): void {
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
