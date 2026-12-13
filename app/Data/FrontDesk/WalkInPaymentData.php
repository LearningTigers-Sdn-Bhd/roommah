<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class WalkInPaymentData extends Data
{
    /**
     * @param  list<array{name: string, amount: string, exempt: bool}>  $taxes
     * @param  array{amount: string, units: int, total: string}|null  $deposit
     */
    public function __construct(
        public string $roomCharges,
        public bool $roomChargesHidden,
        public array $taxes,
        public string $taxesTotal,
        public ?array $deposit,
        public string $totalWithRoomCharges,
        public string $totalWithoutRoomCharges,
    ) {}
}
