<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;

/**
 * Resolves an active, property-scoped payment method eligible for staff recording.
 * Excludes DirectBill (city ledger) and OldSystem (deferred to migration window phase).
 */
final class AvailablePaymentMethod
{
    public function findFor(
        Property $property,
        int $methodId,
        bool $allowOtaCollected = false,
        bool $allowOnline = false,
    ): ?PaymentMethod {
        $excluded = [PaymentMethodType::DirectBill->value, PaymentMethodType::OldSystem->value];

        if (! $allowOtaCollected) {
            $excluded[] = PaymentMethodType::OtaCollected->value;
        }

        if (! $allowOnline) {
            $excluded[] = PaymentMethodType::Online->value;
        }

        $method = PaymentMethod::query()
            ->where('property_id', $property->id)
            ->whereNotIn('type', $excluded)
            ->with(['transactionCode', 'surchargeChargeItem.transactionCode'])
            ->find($methodId);

        if ($method === null || ! $method->active) {
            return null;
        }

        if (! $method->transactionCode->active || $method->transactionCode->kind !== TransactionKind::Payment) {
            return null;
        }

        if ($method->surcharge_type === SurchargeType::None) {
            return $method;
        }

        $item = $method->surchargeChargeItem;

        if ($item === null || ! $item->active || ! $item->transactionCode->active || $item->transactionCode->kind !== TransactionKind::Charge) {
            return null;
        }

        return $method;
    }

    /**
     * @return list<array{id: int, name: string, type: string, requires_reference: bool}>
     */
    public function optionsFor(Property $property): array
    {
        return array_values(PaymentMethod::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->whereNotIn('type', [
                PaymentMethodType::DirectBill->value,
                PaymentMethodType::OldSystem->value,
                PaymentMethodType::Online->value,
            ])
            ->orderBy('position')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'requires_reference'])
            ->map(static fn (PaymentMethod $method): array => [
                'id' => $method->id,
                'name' => $method->name,
                'type' => $method->type->value,
                'requires_reference' => $method->requires_reference,
            ])
            ->all());
    }
}
