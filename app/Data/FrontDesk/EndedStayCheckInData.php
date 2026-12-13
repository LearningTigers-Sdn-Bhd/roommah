<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class EndedStayCheckInData extends Data
{
    public function __construct(
        public string $arrival,
        public string $departure,
        public string $lastNight,
        public string $today,
        public string $tomorrow,
        public ?string $newTotal,
        public ?string $arrivingTodayBlocked,
    ) {}
}
