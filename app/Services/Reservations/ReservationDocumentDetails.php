<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;

final class ReservationDocumentDetails
{
    /** @return list<string> */
    public function cancellationPolicies(Property $property, string $locale): array
    {
        return array_values($property->roomRevenuePolicies()
            ->whereIn('code', [SystemTransactionCode::CancellationRevenue->value, SystemTransactionCode::NoShowRevenue->value])
            ->orderBy('code')
            ->get()
            ->map(static fn (RoomRevenuePolicy $policy): string => trim($locale === 'ms' ? $policy->text_ms : $policy->text_en))
            ->filter()
            ->all());
    }

    /** @return list<string> */
    public function paymentDetails(Property $property): array
    {
        return array_values($property->bankAccounts()->active()->ordered()->get()
            ->map(static fn (PropertyBankAccount $account): string => implode(', ', array_filter([
                $account->bank_name, $account->account_name, $account->account_number, $account->swift_code,
            ])))
            ->all());
    }
}
