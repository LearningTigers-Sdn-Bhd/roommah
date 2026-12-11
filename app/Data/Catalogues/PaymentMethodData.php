<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\PaymentMethod;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PaymentMethodData extends Data
{
    /**
     * @param  list<TransactionCodeVersionData>  $code_versions
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $code,
        public string $type,
        public string $type_label,
        public string $surcharge_type,
        public ?string $surcharge_value,
        public ?int $surcharge_charge_item_id,
        public ?string $surcharge_charge_item_name,
        public bool $requires_reference,
        public int $position,
        public bool $active,
        public array $code_versions,
    ) {}

    public static function fromModel(PaymentMethod $paymentMethod): self
    {
        return new self(
            id: $paymentMethod->id,
            name: $paymentMethod->name,
            code: $paymentMethod->transactionCode->code,
            type: $paymentMethod->type->value,
            type_label: $paymentMethod->type->label(),
            surcharge_type: $paymentMethod->surcharge_type->value,
            surcharge_value: $paymentMethod->surcharge_value,
            surcharge_charge_item_id: $paymentMethod->surcharge_charge_item_id,
            surcharge_charge_item_name: $paymentMethod->surchargeChargeItem?->name,
            requires_reference: $paymentMethod->requires_reference,
            position: $paymentMethod->position,
            active: $paymentMethod->active,
            code_versions: array_values($paymentMethod->transactionCode->versions
                ->sortByDesc('effective_from')
                ->map(static fn ($version): TransactionCodeVersionData => TransactionCodeVersionData::fromVersion($version))
                ->all()),
        );
    }
}
