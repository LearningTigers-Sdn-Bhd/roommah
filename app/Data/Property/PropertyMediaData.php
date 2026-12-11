<?php

declare(strict_types=1);

namespace App\Data\Property;

use Spatie\LaravelData\Data;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertyMediaData extends Data
{
    public function __construct(
        public int $id,
        public string $url,
        public ?string $mime_type,
        public int $size,
        public int $order,
    ) {}

    public static function fromMedia(Media $media, string $url): self
    {
        return new self(
            id: $media->id,
            url: $url,
            mime_type: $media->mime_type,
            size: $media->size,
            order: (int) ($media->order_column ?? 0),
        );
    }
}
