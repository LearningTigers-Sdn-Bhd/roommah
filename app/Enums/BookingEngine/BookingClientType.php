<?php

declare(strict_types=1);

namespace App\Enums\BookingEngine;

use App\Models\BookingEngine\BookingClient;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Who calls the booking engine API. The type decides which endpoints a new token gets, and which properties the client
 * reaches. Sanctum matches abilities exactly, so each group of endpoints has its own.
 */
#[TypeScript]
enum BookingClientType: string
{
    case Microsite = 'microsite';
    case ApiOnly = 'api-only';

    public function label(): string
    {
        return match ($this) {
            self::Microsite => __('Microsite'),
            self::ApiOnly => __('API only'),
        };
    }

    /**
     * @return list<string>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Microsite => [
                BookingClient::ABILITY_LISTING,
                BookingClient::ABILITY_SITE,
                BookingClient::ABILITY_CONTENT,
                BookingClient::ABILITY_CHECKOUT,
            ],
            self::ApiOnly => [BookingClient::ABILITY_CONTENT, BookingClient::ABILITY_CHECKOUT],
        };
    }

    /**
     * Whether a hold needs a trusted `X-Guest-IP` header. We run the microsite, so its value is the guest's.
     */
    public function requiresGuestIp(): bool
    {
        return $this === self::Microsite;
    }

    /**
     * Whether a payment must name one of the property's approved return addresses. The microsite has its own page.
     */
    public function requiresReturnAddress(): bool
    {
        return $this === self::ApiOnly;
    }
}
