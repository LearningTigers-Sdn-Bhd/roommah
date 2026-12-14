<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Data\BookingEngine\BookingHoldPaymentResult;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Integrations\Curlec\CurlecGateway;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingHold;
use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Payments\GatewayPayment;
use App\Services\BookingEngine\BookingClientReach;
use Brick\Money\Money;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Create the Curlec order of an open hold, for the amount the server calculated. A hold has one order: a guest who
 * retries gets the same one, so they cannot pay twice. The order is created before the row is saved, because the call
 * must not hold a database lock. An API only client names one of the property's approved return addresses. The order
 * uses the booking website's payment mode, and the row keeps it.
 */
final class StartBookingHoldPayment
{
    public function __construct(
        private CurlecGateway $gateway,
        private BookingClientReach $reach,
    ) {}

    public function __invoke(?BookingClient $client, BookingHold $hold, ?string $returnUrl = null): BookingHoldPaymentResult
    {
        try {
            return Cache::lock('booking-payment:'.$hold->id, 60)->block(20, fn (): BookingHoldPaymentResult => $this->start($client, $hold->refresh(), $returnUrl));
        } catch (LockTimeoutException) {
            return $this->unavailable();
        }
    }

    private function start(?BookingClient $client, BookingHold $hold, ?string $returnUrl): BookingHoldPaymentResult
    {
        $property = $hold->property;

        if (($client === null && $hold->booking_client_id !== null)
            || ($client !== null && $this->reach->propertyByCode($client, $property->code) === null)) {
            return BookingHoldPaymentResult::refused(BookingHoldPaymentResult::REFUSAL_PROPERTY_NOT_FOUND, __('We could not find that property.'));
        }

        if ($hold->status !== BookingHoldStatus::Held || ! $hold->expires_at->isFuture()) {
            return BookingHoldPaymentResult::refused(BookingHoldPaymentResult::REFUSAL_HOLD_NOT_OPEN, __('This hold is no longer open. Start the booking again.'));
        }

        $currency = $property->settings->currency;
        if ($currency !== 'MYR') {
            return BookingHoldPaymentResult::refused(
                BookingHoldPaymentResult::REFUSAL_PAY_AT_PROPERTY,
                __('Online payment is only available in Malaysian ringgit. Pay at the property instead.'),
            );
        }

        $returnUrl = $client?->type->requiresReturnAddress() ? $returnUrl : null;

        if ($client?->type->requiresReturnAddress()
            && ($returnUrl === null || ! BookingReturnAddress::query()->where('property_id', $property->id)->where('url', $returnUrl)->exists())) {
            return BookingHoldPaymentResult::refused(
                BookingHoldPaymentResult::REFUSAL_RETURN_URL_NOT_ALLOWED,
                __('Use one of the return addresses approved in the booking website settings.'),
            );
        }

        $existing = GatewayPayment::query()->where('property_id', $hold->property_id)->where('booking_hold_id', $hold->id)->first();

        if ($existing !== null) {
            if ($existing->return_url !== $returnUrl) {
                $existing->forceFill(['return_url' => $returnUrl])->save();
            }

            return BookingHoldPaymentResult::started($existing);
        }

        $site = PropertyBookingSite::query()->where('property_id', $property->id)->first();
        if ($site === null || ! $this->gateway->isConfigured($site->payment_mode)) {
            return $this->unavailable();
        }

        $mode = $site->payment_mode;
        try {
            $orderId = $this->gateway->createOrder(
                $mode,
                Money::of($hold->total_amount, $currency)->getMinorAmount()->toInt(),
                $currency,
                'hold-'.$hold->id,
                $hold->token,
            );
        } catch (CurlecRequestFailed $failed) {
            report($failed);

            return $this->unavailable();
        }

        return BookingHoldPaymentResult::started(GatewayPayment::query()->createOrFirst(
            ['booking_hold_id' => $hold->id],
            [
                'property_id' => $hold->property_id,
                'gateway_account' => $this->gateway->account(),
                'mode' => $mode,
                'order_id' => $orderId,
                'amount' => $hold->total_amount,
                'status' => GatewayPaymentStatus::Created,
                'return_url' => $returnUrl,
            ],
        ));
    }

    private function unavailable(): BookingHoldPaymentResult
    {
        return BookingHoldPaymentResult::refused(BookingHoldPaymentResult::REFUSAL_PAYMENT_UNAVAILABLE, __('Online payment is not available at the moment. Try again in a few minutes.'));
    }
}
