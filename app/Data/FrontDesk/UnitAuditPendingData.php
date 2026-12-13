<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitAuditPendingData extends Data
{
    public function __construct(
        public string $businessDate,
        public string $calendarDate,
        public bool $auditing,
        public ?string $notice = null,
    ) {}
}
