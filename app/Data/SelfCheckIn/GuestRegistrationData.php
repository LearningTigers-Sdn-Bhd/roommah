<?php

declare(strict_types=1);

namespace App\Data\SelfCheckIn;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GuestRegistrationData extends Data
{
    public function __construct(
        public bool $primarySigned,
        public bool $staffHelpRequired,
        public bool $identityPhotoRequired,
        public bool $identityReady,
        /** @var array<string, string> */
        public array $fields,
        public ?GuestRegistrationTermsData $terms,
    ) {}
}
