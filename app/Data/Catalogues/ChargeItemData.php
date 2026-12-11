<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\ChargeItem;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChargeItemData extends Data
{
    /**
     * @param  list<ChargeItemChildPriceData>  $child_prices
     * @param  list<TransactionCodeVersionData>  $code_versions
     * @param  list<int>  $tax_ids
     */
    public function __construct(
        public int $id,
        public int $transaction_code_id,
        public string $name,
        public string $code,
        public string $category,
        public string $category_label,
        public ?string $description,
        public ?string $default_amount,
        public string $charging_unit,
        public string $charging_unit_label,
        public bool $allow_override,
        public bool $auto_add,
        public bool $auto_add_channels,
        public bool $housekeeping_item,
        public bool $needs_child_price_review,
        public int $position,
        public bool $active,
        public array $child_prices,
        public array $code_versions,
        public array $tax_ids,
    ) {}

    public static function fromItem(ChargeItem $item): self
    {
        return new self(
            id: $item->id,
            transaction_code_id: $item->transaction_code_id,
            name: $item->name,
            code: $item->transactionCode->code,
            category: $item->transactionCode->category->value,
            category_label: $item->transactionCode->category->label(),
            description: $item->description,
            default_amount: $item->default_amount,
            charging_unit: $item->charging_unit->value,
            charging_unit_label: $item->charging_unit->label(),
            allow_override: $item->allow_override,
            auto_add: $item->auto_add,
            auto_add_channels: $item->auto_add_channels,
            housekeeping_item: $item->housekeeping_item,
            needs_child_price_review: $item->needs_child_price_review,
            position: $item->position,
            active: $item->active,
            child_prices: array_values($item->childPrices
                ->map(static fn ($price): ChargeItemChildPriceData => ChargeItemChildPriceData::fromPrice($price))
                ->all()),
            code_versions: array_values($item->transactionCode->versions
                ->sortByDesc('effective_from')
                ->map(static fn ($version): TransactionCodeVersionData => TransactionCodeVersionData::fromVersion($version))
                ->all()),
            tax_ids: array_values($item->taxes->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all()),
        );
    }
}
