<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum TransactionCategory: string
{
    case Room = 'room';
    case FoodAndBeverage = 'food_and_beverage';
    case Laundry = 'laundry';
    case Minibar = 'minibar';
    case Fee = 'fee';
    case Transport = 'transport';
    case Facility = 'facility';
    case Tax = 'tax';
    case Discount = 'discount';
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case EWallet = 'e_wallet';
    case OtaCollected = 'ota_collected';
    case DirectBill = 'direct_bill';
    case Deposit = 'deposit';
    case Refund = 'refund';
    case Adjustment = 'adjustment';
    case OpeningBalance = 'opening_balance';
    case OldSystem = 'old_system';
    case Online = 'online';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Room => __('Room'),
            self::FoodAndBeverage => __('Food and beverage'),
            self::Laundry => __('Laundry'),
            self::Minibar => __('Minibar'),
            self::Fee => __('Fee'),
            self::Transport => __('Transport'),
            self::Facility => __('Facility'),
            self::Tax => __('Tax'),
            self::Discount => __('Discount'),
            self::Cash => __('Cash'),
            self::Card => __('Card'),
            self::BankTransfer => __('Bank transfer'),
            self::EWallet => __('E-wallet'),
            self::OtaCollected => __('OTA collected'),
            self::DirectBill => __('City ledger'),
            self::Deposit => __('Deposit'),
            self::Refund => __('Refund'),
            self::Adjustment => __('Adjustment'),
            self::OpeningBalance => __('Opening balance'),
            self::OldSystem => __('Old system'),
            self::Online => __('Online'),
            self::Other => __('Other'),
        };
    }

    /**
     * Categories a charge item may use.
     *
     * @return list<self>
     */
    public static function chargeItemCases(): array
    {
        return [
            self::FoodAndBeverage,
            self::Laundry,
            self::Minibar,
            self::Fee,
            self::Transport,
            self::Other,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function chargeItemOptions(): array
    {
        return array_map(
            static fn (self $category): array => ['value' => $category->value, 'label' => $category->label()],
            self::chargeItemCases(),
        );
    }
}
