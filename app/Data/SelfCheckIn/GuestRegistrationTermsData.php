<?php

declare(strict_types=1);

namespace App\Data\SelfCheckIn;

use App\Enums\Property\Locale;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GuestRegistrationTermsData extends Data
{
    public function __construct(
        public int $id,
        public int $version,
        public Locale $locale,
        /** @var list<Locale> */
        public array $locales,
        public string $html,
        /** @var list<array{position: int, text: string}> */
        public array $items,
    ) {}
}
