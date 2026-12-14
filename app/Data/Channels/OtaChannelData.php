<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Models\Channels\OtaChannel;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OtaChannelData extends Data
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $channexCode,
        public bool $isConnectable,
        public int $sortOrder,
        public bool $isActive,
        public bool $isOther,
    ) {}

    public static function fromModel(OtaChannel $channel): self
    {
        return new self(
            id: $channel->id,
            code: $channel->code,
            name: $channel->name,
            channexCode: $channel->channex_code,
            isConnectable: $channel->isConnectable(),
            sortOrder: $channel->sort_order,
            isActive: $channel->is_active,
            isOther: $channel->is_other,
        );
    }
}
