<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rates\RatePlan;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CompanyRateData extends Data
{
    /**
     * @param  list<string>  $roomTypes
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $access,
        public string $market,
        public bool $at_desk,
        public bool $in_portal,
        public array $roomTypes,
    ) {}

    /**
     * @param  list<string>  $roomTypes
     */
    public static function fromPlan(RatePlan $plan, bool $atDesk, bool $inPortal, array $roomTypes = []): self
    {
        return new self(
            id: $plan->id,
            name: $plan->name,
            access: $plan->company_access->value,
            market: $plan->company_market->value,
            at_desk: $atDesk,
            in_portal: $inPortal,
            roomTypes: $roomTypes,
        );
    }
}
