<?php

declare(strict_types=1);

namespace App\Enums\Registration;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum TermsDocumentKind: string
{
    case RegistrationTerms = 'registration_terms';
    case ConfirmationLetter = 'confirmation_letter';

    public function label(): string
    {
        return match ($this) {
            self::RegistrationTerms => __('Registration terms'),
            self::ConfirmationLetter => __('Confirmation letter'),
        };
    }

    public function presetFolder(): string
    {
        return match ($this) {
            self::RegistrationTerms => 'terms',
            self::ConfirmationLetter => 'letters',
        };
    }

    public function allowsChecklistItems(): bool
    {
        return $this === self::RegistrationTerms;
    }
}
