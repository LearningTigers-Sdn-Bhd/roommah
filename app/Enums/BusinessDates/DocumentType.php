<?php

declare(strict_types=1);

namespace App\Enums\BusinessDates;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum DocumentType: string
{
    case Reservation = 'reservation';
    case RegistrationCard = 'registration_card';
    case Folio = 'folio';
    case Receipt = 'receipt';
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case Event = 'event';

    public function code(): int
    {
        return match ($this) {
            self::Reservation => 1,
            self::RegistrationCard => 2,
            self::Folio => 3,
            self::Receipt => 5,
            self::Invoice => 7,
            self::CreditNote => 8,
            self::Event => 9,
        };
    }
}
