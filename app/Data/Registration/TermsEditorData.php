<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Registration\TermsPreset;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TermsEditorData extends Data
{
    /**
     * @param  list<array{value: string, label: string, published: bool}>  $localeOptions
     * @param  array<string, string>  $placeholderValues
     * @param  Collection<int, TermsVersionData>  $history
     */
    public function __construct(
        public int $documentId,
        public TermsDocumentKind $kind,
        public string $locale,
        public array $localeOptions,
        public ?int $version,
        public string $body,
        public bool $isDraft,
        public ?string $publishedAt,
        public ?string $publishedBy,
        public ?string $presetLabel,
        public ?string $newerTemplateBody,
        public array $placeholderValues,
        #[DataCollectionOf(TermsVersionData::class)]
        public Collection $history,
    ) {}

    /**
     * @param  Collection<int, RegistrationCardTerms>  $versions
     * @param  list<Locale>  $publishedLocales
     * @param  array<string, string>  $placeholderValues
     */
    public static function forDocument(
        TermsDocument $document,
        Locale $locale,
        Collection $versions,
        array $publishedLocales,
        TermsPreset $preset,
        array $placeholderValues,
        bool $withMalaysianItems = true,
    ): self {
        $latest = $versions->first();
        $kind = $document->kind;
        $newerTemplate = $latest !== null
            && $latest->preset !== null
            && ($latest->preset_version ?? 0) < $latest->preset->version($locale, $kind);

        return new self(
            documentId: $document->id,
            kind: $kind,
            locale: $locale->value,
            localeOptions: array_map(
                static fn (Locale $option): array => [
                    'value' => $option->value,
                    'label' => $option->label(),
                    'published' => in_array($option, $publishedLocales, true),
                ],
                Locale::cases(),
            ),
            version: $latest?->version,
            body: $latest !== null ? $latest->body : $preset->body($locale, $withMalaysianItems, $kind),
            isDraft: $latest === null,
            publishedAt: $latest?->published_at->toIso8601String(),
            publishedBy: $latest?->publisher?->name,
            presetLabel: $latest?->preset?->label() ?? ($latest === null ? $preset->label() : null),
            newerTemplateBody: $newerTemplate ? $latest->preset->body($locale, $withMalaysianItems, $kind) : null,
            placeholderValues: $placeholderValues,
            history: $versions->map(static fn (RegistrationCardTerms $terms): TermsVersionData => TermsVersionData::fromModel($terms))->values(),
        );
    }
}
