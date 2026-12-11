<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PolicyTab: string
{
    case NoShow = 'no-show';
    case Cancellation = 'cancellation';
    case EarlyDeparture = 'early-departure';
    case LateCheckout = 'late-checkout';

    public function label(): string
    {
        return match ($this) {
            self::NoShow => __('No-show'),
            self::Cancellation => __('Cancellation'),
            self::EarlyDeparture => __('Early departure'),
            self::LateCheckout => __('Late check-out'),
        };
    }

    public function code(): SystemTransactionCode
    {
        return match ($this) {
            self::NoShow => SystemTransactionCode::NoShowRevenue,
            self::Cancellation => SystemTransactionCode::CancellationRevenue,
            self::EarlyDeparture => SystemTransactionCode::EarlyDepartureRevenue,
            self::LateCheckout => SystemTransactionCode::LateCheckoutRevenue,
        };
    }

    /**
     * @return list<PolicyScope>
     */
    public function scopes(): array
    {
        return PolicyScope::allowedFor($this->code());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function scopeOptions(): array
    {
        return array_map(
            static fn (PolicyScope $scope): array => ['value' => $scope->value, 'label' => $scope->label()],
            $this->scopes(),
        );
    }
}
