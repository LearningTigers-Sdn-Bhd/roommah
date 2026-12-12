<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\RoutingRuleResult;
use App\Enums\Folio\RoutingRuleSource;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

/**
 * Removes a Manual routing rule. Refuses BillingMode rules. Posted lines remain unaffected.
 */
final class RemoveRoutingRule
{
    public function __construct(private StaffProperties $staffProperties) {}

    public function __invoke(User $actor, FolioRoutingRule $rule): RoutingRuleResult
    {
        $rule->loadMissing('reservation');

        if (! $this->staffProperties->mayWorkAt($actor, $rule->reservation->property_id)) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_RULE_NOT_FOUND);
        }

        return DB::transaction(function () use ($actor, $rule): RoutingRuleResult {
            $current = FolioRoutingRule::query()->with('reservation')->lockForUpdate()->find($rule->id);

            if ($current === null) {
                return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_RULE_NOT_FOUND);
            }

            if ($current->source !== RoutingRuleSource::Manual) {
                return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_RULE_NOT_MANUAL);
            }

            $current->delete();
            $propertyId = $current->reservation->property_id;

            activity()
                ->performedOn($current->reservation)
                ->causedBy($actor)
                ->event('routing_rule.removed')
                ->withProperties([
                    'property_id' => $propertyId,
                    'routing_rule_id' => $current->id,
                    'reservation_unit_id' => $current->reservation_unit_id,
                    'category' => $current->category?->value,
                    'transaction_code_id' => $current->transaction_code_id,
                    'target_folio_id' => $current->target_folio_id,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Routing rule removed');

            return RoutingRuleResult::removed($current);
        });
    }
}
