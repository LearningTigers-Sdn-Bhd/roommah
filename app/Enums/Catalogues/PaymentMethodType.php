<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PaymentMethodType: string
{
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case EWallet = 'e_wallet';
    case OtaCollected = 'ota_collected';
    case DirectBill = 'direct_bill';
    case OldSystem = 'old_system';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('Cash'),
            self::Card => __('Card'),
            self::BankTransfer => __('Bank transfer'),
            self::EWallet => __('E-wallet'),
            self::OtaCollected => __('OTA collected'),
            self::DirectBill => __('City ledger'),
            self::OldSystem => __('Old system'),
            self::Online => __('Online'),
        };
    }

    public function category(): TransactionCategory
    {
        return match ($this) {
            self::Cash => TransactionCategory::Cash,
            self::Card => TransactionCategory::Card,
            self::BankTransfer => TransactionCategory::BankTransfer,
            self::EWallet => TransactionCategory::EWallet,
            self::OtaCollected => TransactionCategory::OtaCollected,
            self::DirectBill => TransactionCategory::DirectBill,
            self::OldSystem => TransactionCategory::OldSystem,
            self::Online => TransactionCategory::Online,
        };
    }

    public function requiresReferenceByDefault(): bool
    {
        return in_array($this, [self::Card, self::BankTransfer, self::EWallet], true);
    }

    /**
     * Types staff can add.
     *
     * @return list<self>
     */
    public static function addableCases(): array
    {
        return [self::Cash, self::Card, self::BankTransfer, self::EWallet];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function addableOptions(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::addableCases(),
        );
    }
}
