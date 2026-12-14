<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use App\Data\Property\PropertySummaryData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AdminDashboardSummaryData extends Data
{
    /**
     * @param  list<array{status: string, count: int, url: string}>  $statuses
     * @param  list<array{month: string, signUps: int, goLives: int}>  $growth
     * @param  list<array{property: PropertySummaryData, change: string, at: string, url: string}>  $recent
     */
    public function __construct(
        public int $propertyCount,
        public array $statuses,
        public array $growth,
        public array $recent,
    ) {}
}
