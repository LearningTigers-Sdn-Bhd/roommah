<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\ChargeItem;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChargeItemOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $active,
    ) {}

    public static function fromItem(ChargeItem $item): self
    {
        return new self($item->id, $item->name, $item->active);
    }
}
