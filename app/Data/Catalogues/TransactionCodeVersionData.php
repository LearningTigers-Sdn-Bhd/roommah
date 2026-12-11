<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\TransactionCodeVersion;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TransactionCodeVersionData extends Data
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $effective_from,
        public ?string $changed_by_name,
        public bool $original,
    ) {}

    public static function fromVersion(TransactionCodeVersion $version): self
    {
        return new self(
            id: $version->id,
            code: $version->code,
            name: $version->name,
            effective_from: $version->effective_from->toDateString(),
            changed_by_name: $version->changedBy?->name,
            original: $version->changed_by_id === null,
        );
    }
}
