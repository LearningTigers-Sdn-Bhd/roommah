<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CheckOutRoomShareData extends Data
{
    public function __construct(
        public string $room,
        public string $amount,
        public bool $isOwn,
    ) {}
}
