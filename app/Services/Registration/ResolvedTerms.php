<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Property\Locale;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;

/**
 * The resolved terms a card shows: document, chosen locale, latest version, and available locales.
 */
final readonly class ResolvedTerms
{
    /**
     * @param  non-empty-list<Locale>  $locales
     */
    public function __construct(
        public TermsDocument $document,
        public Locale $locale,
        public RegistrationCardTerms $terms,
        public array $locales,
    ) {}
}
