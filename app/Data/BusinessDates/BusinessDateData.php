<?php

declare(strict_types=1);

namespace App\Data\BusinessDates;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Models\BusinessDates\BusinessDate;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BusinessDateData extends Data
{
    public function __construct(
        public string $date,
        public BusinessDateStatus $status,
        public string $system_date,
    ) {}

    public static function fromBusinessDate(BusinessDate $businessDate, CarbonImmutable $systemDate): self
    {
        return new self(
            date: $businessDate->date->toDateString(),
            status: $businessDate->status,
            system_date: $systemDate->toDateString(),
        );
    }
}
