<?php

declare(strict_types=1);

namespace App\Data\Group;

use App\Data\Property\PropertySummaryData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GroupDashboardRow extends Data
{
    /** @param array<string, mixed>|null $alerts
     * @param  array<string, mixed>|null  $figures
     */
    public function __construct(
        public PropertySummaryData $property,
        public ?string $currency,
        public ?array $alerts,
        public ?array $figures,
    ) {}
}
