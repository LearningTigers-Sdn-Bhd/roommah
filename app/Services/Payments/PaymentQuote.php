<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Actions\Payments\PaymentResult;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use App\Services\Catalogues\TaxCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Calculates payment surcharge, surcharge tax, and total to collect without writing.
 * Shared by the quote endpoint and RecordPayment under lock.
 */
final class PaymentQuote
{
    public function __construct(
        private TaxCalculator $taxCalculator,
        private AvailablePaymentMethod $availableMethod,
    ) {}

    /** @return array{PaymentMethod|null, PaymentQuoteResult} */
    public function forRecording(Property $property, ?string $nationalityCode, NewPaymentData $data): array
    {
        $method = $this->availableMethod->findFor($property, $data->paymentMethodId, $data->allowOtaCollected, $data->allowOnline);

        return [
            $method,
            $method === null
                ? PaymentQuoteResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE)
                : $this->quoteFor($property, $nationalityCode, $method, $data->amount),
        ];
    }

    public function quoteFor(Property $property, ?string $nationalityCode, PaymentMethod $method, string $amount): PaymentQuoteResult
    {
        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $amount) !== 1 || ! BigDecimal::of($amount)->isPositive()) {
            return PaymentQuoteResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $property->loadMissing('settings');
        $currency = $property->settings?->currency;

        if ($currency === null) {
            return PaymentQuoteResult::refused(PaymentResult::REFUSAL_MISSING_PRICING_CONFIG);
        }

        $paid = Money::of($amount, $currency);
        $noSurchargeTypes = [PaymentMethodType::OldSystem, PaymentMethodType::OtaCollected, PaymentMethodType::Online];
        $surchargeType = in_array($method->type, $noSurchargeTypes, true) ? SurchargeType::None : $method->surcharge_type;

        $surcharge = match ($surchargeType) {
            SurchargeType::None => Money::zero($currency),
            SurchargeType::Fixed => Money::of((string) ($method->surcharge_value ?? '0'), $currency),
            SurchargeType::Percent => $paid->multipliedBy(
                BigDecimal::of((string) ($method->surcharge_value ?? '0'))->dividedBy(100, 6),
                RoundingMode::HalfUp,
            ),
        };

        if ($surcharge->isZero()) {
            return PaymentQuoteResult::quoted($paid, $surcharge, null);
        }

        $method->loadMissing('surchargeChargeItem.transactionCode');
        $item = $method->surchargeChargeItem;

        if ($item === null || ! $item->active || ! $item->transactionCode->active) {
            return PaymentQuoteResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
        }

        $tax = $this->taxCalculator->calculate($property, $item->transactionCode, $surcharge, '1', $nationalityCode);

        if (! $tax->isCalculated()) {
            return PaymentQuoteResult::refused((string) $tax->refusalReason);
        }

        return PaymentQuoteResult::quoted($paid, $surcharge, $tax);
    }
}
