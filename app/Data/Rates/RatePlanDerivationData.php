<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\RateDerivation;
use App\Models\Rates\RatePlan;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanDerivationData extends Data
{
    /**
     * @param  list<array{id: int, name: string}>  $parents
     */
    public function __construct(
        public ?int $parentRatePlanId,
        public ?RateDerivation $derivation,
        public ?string $direction,
        public ?string $value,
        public array $parents,
        public ?string $cannotFollowReason,
    ) {}

    /**
     * @param  Collection<int, RatePlan>  $eligibleParents
     */
    public static function forPlan(RatePlan $ratePlan, Collection $eligibleParents, ?string $cannotFollowReason): self
    {
        $direction = null;
        $value = null;

        if ($ratePlan->derivation_value !== null) {
            $decimal = BigDecimal::of($ratePlan->derivation_value);
            $direction = $decimal->isNegative() ? 'down' : 'up';
            $value = $decimal->abs()->toScale(2)->__toString();
        }

        return new self(
            parentRatePlanId: $ratePlan->parent_rate_plan_id,
            derivation: $ratePlan->derivation,
            direction: $direction,
            value: $value,
            parents: array_values($eligibleParents->map(static fn (RatePlan $parent): array => [
                'id' => $parent->id,
                'name' => $parent->name,
            ])->all()),
            cannotFollowReason: $cannotFollowReason,
        );
    }
}
