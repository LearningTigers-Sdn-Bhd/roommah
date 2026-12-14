<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Payments\GatewayPaymentStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Payments\GatewayPayment;
use App\Services\Folio\Contracts\StayLedgerRepository;
use Illuminate\Support\Facades\DB;

final class RecordCapturedStayOrder
{
    public function __construct(private StayLedgerRepository $stays, private RecordPayment $record) {}

    public function __invoke(GatewayPayment $payment): ?string
    {
        return DB::transaction(function () use ($payment): ?string {
            $unitId = $payment->reservation_unit_id;
            $purpose = $payment->stay_payment_purpose;
            if ($unitId === null || $purpose === null || $payment->booking_hold_id !== null
                || $payment->status !== GatewayPaymentStatus::Paid || $payment->gateway_payment_id === null) {
                return 'invalid_stay_order';
            }

            $unit = $this->stays->lockUnit($payment->property_id, $unitId);
            if ($unit === null || $unit->unitProperty()->settings->currency !== $payment->stay_currency) {
                return 'invalid_stay_order';
            }

            $method = PaymentMethod::query()->where('property_id', $payment->property_id)
                ->where('type', PaymentMethodType::Online)->where('active', true)->first();
            if ($method === null) {
                return 'online_payment_method_unavailable';
            }

            $result = ($this->record)(null, $unit->unitReservation(), null, $unit, new NewPaymentData(
                paymentMethodId: $method->id,
                purpose: $purpose,
                amount: $payment->amount,
                reference: $payment->gateway_payment_id,
                idempotencyKey: "online:{$payment->order_id}:{$unitId}",
                allowOnline: true,
                guestPaysTaxes: true,
            ));

            return $result->refusal;
        });
    }
}
