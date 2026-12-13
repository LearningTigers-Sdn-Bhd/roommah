<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CheckInAllEndedStayData extends Data
{
    public function __construct(
        public string $stayDates,
        public bool $oneNight,
        public string $lastNight,
        public string $today,
        public string $tomorrow,
        public ?string $arrivingTodayBlocked,
    ) {}
}
