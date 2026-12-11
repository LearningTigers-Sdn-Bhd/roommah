<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One room revenue policy as the form edits it.
 */
#[TypeScript]
final class RoomRevenuePolicyData extends Data
{
    /**
     * @param  list<RoomRevenuePolicyStepData>  $steps
     * @param  list<int>  $taxIds
     */
    public function __construct(
        public PolicyChargeMode $chargeMode,
        public ?string $amount,
        public ?string $percent,
        public ?PolicyRateBasis $percentBasis,
        public PolicyScope $appliesTo,
        public array $steps,
        public bool $ownTaxes,
        public array $taxIds,
        public string $textEn,
        public string $textMs,
    ) {}

    /**
     * @param  list<int>  $taxIds
     * @param  Collection<int, RoomRevenuePolicyStep>  $steps
     */
    public static function fromModel(RoomRevenuePolicy $policy, array $taxIds, Collection $steps): self
    {
        return new self(
            chargeMode: $policy->charge_mode,
            amount: $policy->amount,
            percent: $policy->percent,
            percentBasis: $policy->percent_basis,
            appliesTo: $policy->applies_to,
            steps: array_values($steps->map(static fn (RoomRevenuePolicyStep $step): RoomRevenuePolicyStepData => RoomRevenuePolicyStepData::fromModel($step))->all()),
            ownTaxes: $policy->own_taxes,
            taxIds: $taxIds,
            textEn: $policy->text_en,
            textMs: $policy->text_ms,
        );
    }
}
