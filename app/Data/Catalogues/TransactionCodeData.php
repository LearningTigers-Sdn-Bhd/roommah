<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\TransactionCode;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TransactionCodeData extends Data
{
    /**
     * @param  list<TransactionCodeVersionData>  $versions
     */
    public function __construct(
        public int $id,
        public ?string $system_key,
        public string $code,
        public string $name,
        public string $kind,
        public string $kind_label,
        public string $category,
        public string $category_label,
        public bool $is_system,
        public bool $active,
        public array $versions,
    ) {}

    public static function fromCode(TransactionCode $code): self
    {
        return new self(
            id: $code->id,
            system_key: $code->system_key,
            code: $code->code,
            name: $code->name,
            kind: $code->kind->value,
            kind_label: $code->kind->label(),
            category: $code->category->value,
            category_label: $code->category->label(),
            is_system: $code->is_system,
            active: $code->active,
            versions: array_values($code->versions
                ->sortByDesc('effective_from')
                ->map(static fn ($version): TransactionCodeVersionData => TransactionCodeVersionData::fromVersion($version))
                ->all()),
        );
    }
}
