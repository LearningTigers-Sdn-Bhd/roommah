<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\Discount;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class DiscountData extends Data
{
    /**
     * @param  list<int>  $selected_transaction_code_ids
     * @param  list<string>  $selected_transaction_codes
     * @param  list<TransactionCodeVersionData>  $code_versions
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $code,
        public string $type,
        public string $type_label,
        public ?string $value,
        public bool $allow_override,
        public string $scope,
        public string $scope_label,
        public array $selected_transaction_code_ids,
        public array $selected_transaction_codes,
        public int $position,
        public bool $active,
        public array $code_versions,
    ) {}

    public static function fromModel(Discount $discount): self
    {
        $selected = $discount->selectedTransactionCodes->sortBy('code')->values();

        return new self(
            id: $discount->id,
            name: $discount->name,
            code: $discount->transactionCode->code,
            type: $discount->type->value,
            type_label: $discount->type->label(),
            value: $discount->value,
            allow_override: $discount->allow_override,
            scope: $discount->scope->value,
            scope_label: $discount->scope->label(),
            selected_transaction_code_ids: array_values($selected->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all()),
            selected_transaction_codes: array_values($selected->map(static fn ($code): string => $code->code.' — '.$code->name)->all()),
            position: $discount->position,
            active: $discount->active,
            code_versions: array_values($discount->transactionCode->versions
                ->sortByDesc('effective_from')
                ->map(static fn ($version): TransactionCodeVersionData => TransactionCodeVersionData::fromVersion($version))
                ->all()),
        );
    }
}
