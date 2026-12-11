<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use Spatie\LaravelData\Data;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RoomTypePhotoData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $mime_type,
        public int $size,
        public int $order,
        public string $url,
    ) {}

    public static function fromMedia(Media $media, string $url): self
    {
        return new self(
            id: $media->id,
            name: $media->file_name,
            mime_type: $media->mime_type,
            size: $media->size,
            order: (int) ($media->order_column ?? 0),
            url: $url,
        );
    }
}
