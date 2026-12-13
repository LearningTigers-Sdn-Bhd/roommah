<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;

final class CheckOutDamageData extends Data
{
    public function __construct(
        public string $amount,
        public ?string $note = null,
    ) {}
}
