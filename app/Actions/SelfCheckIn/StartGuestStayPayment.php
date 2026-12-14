<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\PaymentMode;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Integrations\Curlec\CurlecGateway;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Payments\GatewayPayment;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\FolioBalance;
use App\Services\SelfCheckIn\SelfCheckInPayment;
use App\Services\SelfCheckIn\StayAccess;
use Brick\Money\Money;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class StartGuestStayPayment
{
    public function __construct(
        private StayAccess $access,
        private SelfCheckInPayment $advance,
        private FolioBalance $balance,
        private CurrentBusinessDate $date,
        private CurlecGateway $gateway,
    ) {}

    /** @return array{orderId: string, key: string, amount: int, currency: string, testMode: bool} */
    public function __invoke(Property $property, int $grantId): array
    {
        $stay = $this->access->resolve($property, $grantId) ?? throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
        try {
            return Cache::lock('stay-payment:'.$property->id.':'.$stay->id, 60)->block(5, fn (): array => $this->start($property, $grantId));
        } catch (LockTimeoutException|CurlecRequestFailed) {
            throw $this->unavailable();
        }
    }

    /** @return array{orderId: string, key: string, amount: int, currency: string, testMode: bool} */
    private function start(Property $property, int $grantId): array
    {
        $stay = $this->access->resolve($property, $grantId) ?? throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
        $property->loadMissing('settings');
        $mode = PropertyBookingSite::query()->where('property_id', $property->id)->first()?->payment_mode;
        if ($mode === null || ! $this->gateway->isConfigured($mode) || $this->date->get($property)?->status !== BusinessDateStatus::Open
            || ! PaymentMethod::query()->where('property_id', $property->id)->where('type', PaymentMethodType::Online)->where('active', true)->exists()) {
            throw $this->unavailable();
        }
        $purpose = $stay->status === UnitStatus::Confirmed ? PaymentPurpose::Advance : PaymentPurpose::Settlement;
        $folio = Folio::query()->where('property_id', $property->id)->where('reservation_unit_id', $stay->id)
            ->where('type', FolioType::Unit)->where('status', FolioStatus::Open)->whereNull('payer_company_id')->first();
        $currency = $property->settings->currency;
        $amount = Money::of($purpose === PaymentPurpose::Advance ? $this->advance->shortfall($stay)
            : ($folio === null ? '0.00' : $this->balance->forFolio($folio)), $currency);
        if ($amount->isNegativeOrZero()) {
            throw ActionRefused::because(__('Nothing is due for this stay.'), 'nothing_due', 409);
        }
        $order = GatewayPayment::query()->where('property_id', $property->id)->where('reservation_unit_id', $stay->id)
            ->where('mode', $mode)->where('gateway_account', $this->gateway->account())
            ->where('stay_currency', $currency)->where('stay_payment_purpose', $purpose)
            ->where('amount', (string) $amount->getAmount())->where('status', '<>', GatewayPaymentStatus::Paid)->latest('id')->first();
        $order ??= $this->create($property->id, $stay->id, $purpose, $mode, $amount);

        return ['orderId' => $order->order_id, 'key' => $this->gateway->keyId($mode), 'amount' => $amount->getMinorAmount()->toInt(), 'currency' => $currency, 'testMode' => $mode === PaymentMode::Test];
    }

    private function create(int $propertyId, int $unitId, PaymentPurpose $purpose, PaymentMode $mode, Money $amount): GatewayPayment
    {
        $currency = $amount->getCurrency()->getCurrencyCode();
        $reference = 'stay-'.$unitId.'-'.Str::lower(Str::random(18));
        $orderId = $this->gateway->createOrder($mode, $amount->getMinorAmount()->toInt(), $currency, $reference, $reference);

        return GatewayPayment::query()->create([
            'property_id' => $propertyId, 'reservation_unit_id' => $unitId,
            'gateway_account' => $this->gateway->account(), 'mode' => $mode, 'order_id' => $orderId,
            'stay_payment_purpose' => $purpose, 'stay_currency' => $currency,
            'amount' => (string) $amount->getAmount(), 'status' => GatewayPaymentStatus::Created,
        ]);
    }

    private function unavailable(): ActionRefused
    {
        return ActionRefused::because(__('Online payment is unavailable. Try again later or ask the front desk.'), 'payment_unavailable', 409);
    }
}
