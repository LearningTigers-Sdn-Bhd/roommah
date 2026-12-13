<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsDocumentKind;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TermsDocumentData extends Data
{
    /**
     * @param  list<array{locale: string, label: string, version: int|null}>  $languages
     */
    public function __construct(
        public int $id,
        public TermsDocumentKind $kind,
        public string $name,
        public bool $isDefault,
        public bool $canDelete,
        public int $roomTypeCount,
        public array $languages,
        public ?string $lastPublishedAt,
    ) {}

    public static function fromModel(TermsDocument $document): self
    {
        $versions = $document->versions;
        $latestPublished = $versions->sortByDesc('published_at')->first();

        return new self(
            id: $document->id,
            kind: $document->kind,
            name: $document->name,
            isDefault: $document->is_default,
            canDelete: ! $document->is_default && $document->room_types_count === 0,
            roomTypeCount: $document->room_types_count,
            languages: array_map(
                static function (Locale $locale) use ($versions): array {
                    $maxVersion = $versions
                        ->filter(static fn (RegistrationCardTerms $term): bool => $term->locale === $locale)
                        ->max('version');

                    return [
                        'locale' => $locale->value,
                        'label' => $locale->label(),
                        'version' => is_int($maxVersion) ? $maxVersion : null,
                    ];
                },
                Locale::cases(),
            ),
            lastPublishedAt: $latestPublished?->published_at->toIso8601String(),
        );
    }
}
