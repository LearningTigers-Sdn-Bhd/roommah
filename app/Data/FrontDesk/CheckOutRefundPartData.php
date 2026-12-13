<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CheckOutRefundPartData extends Data
{
    public function __construct(
        public string $purpose,
        public string $method,
        public ?string $reference,
        public string $amount,
    ) {}
}
