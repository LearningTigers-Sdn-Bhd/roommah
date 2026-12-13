<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsDocumentKind;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use App\Models\Rooms\RoomType;

/**
 * Resolves the right registration terms document, locale, and latest published version.
 */
final class RegistrationTermsResolver
{
    public function resolve(
        Property $property,
        ?RoomType $roomType = null,
        ?Guest $guest = null,
        ?Locale $requested = null,
    ): ?ResolvedTerms {
        $property->loadMissing('settings');

        foreach ($this->candidateDocuments($property, $roomType) as $document) {
            $locales = $this->localesOf($document);

            if ($locales === []) {
                continue;
            }

            $locale = $this->startingLocale(
                $locales,
                $requested,
                $guest?->preferred_locale,
                $property->settings?->default_locale,
            );

            $terms = $document->versions()
                ->forLocale($locale)
                ->orderByDesc('version')
                ->firstOrFail();

            return new ResolvedTerms($document, $locale, $terms, $locales);
        }

        return null;
    }

    /**
     * @return list<TermsDocument>
     */
    private function candidateDocuments(Property $property, ?RoomType $roomType): array
    {
        $documents = [];

        if ($roomType !== null && $roomType->property_id === $property->id && $roomType->terms_document_id !== null) {
            $own = TermsDocument::query()
                ->where('property_id', $property->id)
                ->ofKind(TermsDocumentKind::RegistrationTerms)
                ->find($roomType->terms_document_id);

            if ($own !== null) {
                $documents[] = $own;
            }
        }

        $default = TermsDocument::query()
            ->where('property_id', $property->id)
            ->ofKind(TermsDocumentKind::RegistrationTerms)
            ->where('is_default', true)
            ->first();

        if ($default !== null && ($documents === [] || $documents[0]->id !== $default->id)) {
            $documents[] = $default;
        }

        return $documents;
    }

    /**
     * @return list<Locale>
     */
    private function localesOf(TermsDocument $document): array
    {
        /** @var list<Locale> $published */
        $published = $document->versions()
            ->distinct()
            ->pluck('locale')
            ->map(static fn (mixed $value): Locale => $value instanceof Locale ? $value : Locale::from((string) $value))
            ->all();

        return array_values(array_filter(
            Locale::cases(),
            static fn (Locale $locale): bool => in_array($locale, $published, true),
        ));
    }

    /**
     * @param  non-empty-list<Locale>  $available
     */
    private function startingLocale(array $available, ?Locale ...$preferences): Locale
    {
        foreach ($preferences as $preference) {
            if ($preference !== null && in_array($preference, $available, true)) {
                return $preference;
            }
        }

        return $available[0];
    }
}
