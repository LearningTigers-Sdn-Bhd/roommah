<?php

declare(strict_types=1);

namespace App\Enums\EInvoice;

enum EInvoiceEnvironment: string
{
    /** Nothing is sent. Documents are built and stored, for checks. */
    case Offline = 'offline';
    case Sandbox = 'sandbox';
    case Production = 'production';

    public function apiUrl(): ?string
    {
        return match ($this) {
            self::Offline => null,
            self::Sandbox => (string) config('services.myinvois.sandbox_url'),
            self::Production => (string) config('services.myinvois.production_url'),
        };
    }
}
