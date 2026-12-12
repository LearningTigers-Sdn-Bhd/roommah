<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Models\Guests\GuestNote;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One note on the guest page. Expects the `author` relation to be loaded.
 */
#[TypeScript]
final class GuestNoteData extends Data
{
    public function __construct(
        public int $id,
        public string $body,
        public ?string $authorName,
        public string $createdAt,
    ) {}

    public static function fromModel(GuestNote $note): self
    {
        return new self(
            id: $note->id,
            body: $note->body,
            authorName: $note->author?->name,
            createdAt: $note->created_at?->toIso8601String() ?? '',
        );
    }
}
