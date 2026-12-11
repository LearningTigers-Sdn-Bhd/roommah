<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use InvalidArgumentException;

/**
 * Country-based catalogue presets. Stored names stay in plain English rather than using __()
 * so seeded rows do not depend on the admin's current language.
 */
final class CataloguePresets
{
    /**
     * @return list<SystemTransactionCode>
     */
    public function transactionCodes(string $countryCode): array
    {
        return match (strtoupper($countryCode)) {
            'MY' => SystemTransactionCode::cases(),
            default => array_values(array_filter(
                SystemTransactionCode::cases(),
                static fn (SystemTransactionCode $code): bool => ! in_array($code, [
                    SystemTransactionCode::SstTax,
                    SystemTransactionCode::TourismTax,
                ], true),
            )),
        };
    }

    public function defaultCodeName(SystemTransactionCode $code): string
    {
        return match ($code) {
            SystemTransactionCode::RoomRevenue => 'Room revenue',
            SystemTransactionCode::NoShowRevenue => 'No-show revenue',
            SystemTransactionCode::CancellationRevenue => 'Cancellation revenue',
            SystemTransactionCode::LateCheckoutRevenue => 'Late checkout revenue',
            SystemTransactionCode::EarlyDepartureRevenue => 'Early departure revenue',
            SystemTransactionCode::DayUseRevenue => 'Day use',
            SystemTransactionCode::FoodAndBeverageRevenue => 'Food and beverage',
            SystemTransactionCode::LaundryRevenue => 'Laundry',
            SystemTransactionCode::MinibarRevenue => 'Minibar',
            SystemTransactionCode::FeeRevenue => 'General fee',
            SystemTransactionCode::DamageRevenue => 'Damage',
            SystemTransactionCode::SstTax => 'SST',
            SystemTransactionCode::TourismTax => 'Tourism tax',
            SystemTransactionCode::CashPayment => 'Cash',
            SystemTransactionCode::CardPayment => 'Card',
            SystemTransactionCode::BankTransferPayment => 'Bank transfer',
            SystemTransactionCode::EWalletPayment => 'E-wallet',
            SystemTransactionCode::OtaCollectedPayment => 'OTA collected',
            SystemTransactionCode::DirectBillPayment => 'City ledger',
            SystemTransactionCode::SecurityDeposit => 'Security deposit',
            SystemTransactionCode::Refund => 'Refund',
            SystemTransactionCode::Adjustment => 'Adjustment',
            SystemTransactionCode::Discount => 'Discount',
            SystemTransactionCode::OpeningBalance => 'Opening balance',
            SystemTransactionCode::OldSystemPayment => 'Old system',
            SystemTransactionCode::OnlinePayment => 'Online',
            SystemTransactionCode::FolioTransfer => 'Credit transfer',
        };
    }

    /**
     * @return list<SystemTransactionCode>
     */
    public function chargeItemCodes(): array
    {
        return [
            SystemTransactionCode::FoodAndBeverageRevenue,
            SystemTransactionCode::LaundryRevenue,
            SystemTransactionCode::MinibarRevenue,
            SystemTransactionCode::FeeRevenue,
            SystemTransactionCode::DamageRevenue,
        ];
    }

    /**
     * @return list<array{systemCode: SystemTransactionCode, type: PaymentMethodType, requiresReference: bool, active: bool}>
     */
    public function paymentMethods(string $countryCode): array
    {
        return match (strtoupper($countryCode)) {
            'MY' => [
                ['systemCode' => SystemTransactionCode::CashPayment, 'type' => PaymentMethodType::Cash, 'requiresReference' => false, 'active' => true],
                ['systemCode' => SystemTransactionCode::CardPayment, 'type' => PaymentMethodType::Card, 'requiresReference' => true, 'active' => true],
                ['systemCode' => SystemTransactionCode::BankTransferPayment, 'type' => PaymentMethodType::BankTransfer, 'requiresReference' => true, 'active' => true],
                ['systemCode' => SystemTransactionCode::EWalletPayment, 'type' => PaymentMethodType::EWallet, 'requiresReference' => true, 'active' => true],
                ['systemCode' => SystemTransactionCode::OtaCollectedPayment, 'type' => PaymentMethodType::OtaCollected, 'requiresReference' => false, 'active' => true],
                ['systemCode' => SystemTransactionCode::DirectBillPayment, 'type' => PaymentMethodType::DirectBill, 'requiresReference' => false, 'active' => false],
                ['systemCode' => SystemTransactionCode::OldSystemPayment, 'type' => PaymentMethodType::OldSystem, 'requiresReference' => true, 'active' => false],
                ['systemCode' => SystemTransactionCode::OnlinePayment, 'type' => PaymentMethodType::Online, 'requiresReference' => false, 'active' => true],
            ],
            default => [
                ['systemCode' => SystemTransactionCode::CashPayment, 'type' => PaymentMethodType::Cash, 'requiresReference' => false, 'active' => true],
                ['systemCode' => SystemTransactionCode::CardPayment, 'type' => PaymentMethodType::Card, 'requiresReference' => true, 'active' => true],
                ['systemCode' => SystemTransactionCode::BankTransferPayment, 'type' => PaymentMethodType::BankTransfer, 'requiresReference' => true, 'active' => true],
                ['systemCode' => SystemTransactionCode::DirectBillPayment, 'type' => PaymentMethodType::DirectBill, 'requiresReference' => false, 'active' => false],
                ['systemCode' => SystemTransactionCode::OldSystemPayment, 'type' => PaymentMethodType::OldSystem, 'requiresReference' => true, 'active' => false],
                ['systemCode' => SystemTransactionCode::OnlinePayment, 'type' => PaymentMethodType::Online, 'requiresReference' => false, 'active' => true],
            ],
        };
    }

    /**
     * @return list<array{systemCode: SystemTransactionCode, name: string, code: string, rateType: TaxRateType, rate: string, foreignGuestsOnly: bool, collectAtCheckIn: bool, canBeWaived: bool}>
     */
    public function taxes(string $countryCode): array
    {
        return match (strtoupper($countryCode)) {
            'MY' => [
                [
                    'systemCode' => SystemTransactionCode::SstTax,
                    'name' => 'Service Tax (SST)',
                    'code' => 'SST',
                    'rateType' => TaxRateType::Percent,
                    'rate' => '8.00',
                    'foreignGuestsOnly' => false,
                    'collectAtCheckIn' => false,
                    'canBeWaived' => false,
                ],
                [
                    'systemCode' => SystemTransactionCode::TourismTax,
                    'name' => 'Tourism tax',
                    'code' => 'TTX',
                    'rateType' => TaxRateType::Flat,
                    'rate' => '10.00',
                    'foreignGuestsOnly' => true,
                    'collectAtCheckIn' => true,
                    'canBeWaived' => true,
                ],
            ],
            default => [],
        };
    }

    /**
     * @return array{scope: PolicyScope, textEn: string, textMs: string}
     */
    public function policyDefaults(SystemTransactionCode $code): array
    {
        return match ($code) {
            SystemTransactionCode::NoShowRevenue => [
                'scope' => PolicyScope::FirstNight,
                'textEn' => 'No charge for a no-show.',
                'textMs' => 'Tiada caj untuk tidak hadir.',
            ],
            SystemTransactionCode::CancellationRevenue => [
                'scope' => PolicyScope::FirstNight,
                'textEn' => 'No charge for cancellation.',
                'textMs' => 'Tiada caj untuk pembatalan.',
            ],
            SystemTransactionCode::EarlyDepartureRevenue => [
                'scope' => PolicyScope::UnusedNights,
                'textEn' => 'No charge for early departure.',
                'textMs' => 'Tiada caj untuk berlepas awal.',
            ],
            SystemTransactionCode::LateCheckoutRevenue => [
                'scope' => PolicyScope::OneCharge,
                'textEn' => 'No charge for late check-out.',
                'textMs' => 'Tiada caj untuk daftar keluar lewat.',
            ],
            default => throw new InvalidArgumentException("[{$code->value}] has no room revenue policy."),
        };
    }
}
