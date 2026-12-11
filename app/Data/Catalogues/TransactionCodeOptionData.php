<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\TransactionCode;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TransactionCodeOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public bool $active,
    ) {}

    public static function fromCode(TransactionCode $code): self
    {
        return new self($code->id, $code->code, $code->name, $code->active);
    }
}
