<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\RoutingRuleResult;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\RoutingRuleSource;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

/**
 * Creates a future-routing rule for a reservation. Posted lines stay where they are; only later postings follow it.
 */
final class CreateRoutingRule
{
    public function __construct(private StaffProperties $staffProperties) {}

    public function __invoke(
        Reservation $reservation,
        Folio $targetFolio,
        RoutingRuleSource $source,
        ?int $reservationUnitId = null,
        ?TransactionCategory $category = null,
        ?int $transactionCodeId = null,
    ): RoutingRuleResult {
        if ($targetFolio->property_id !== $reservation->property_id || $targetFolio->reservation_id !== $reservation->id) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_INVALID_TARGET);
        }

        if ($category !== null && $transactionCodeId !== null) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_INVALID_SELECTOR);
        }

        if ($reservationUnitId !== null && ! ReservationUnit::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->whereKey($reservationUnitId)
            ->exists()) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_INVALID_SELECTOR);
        }

        if ($transactionCodeId !== null && ! TransactionCode::query()
            ->where('property_id', $reservation->property_id)
            ->where('kind', TransactionKind::Charge->value)
            ->where('active', true)
            ->whereKey($transactionCodeId)
            ->exists()) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_INVALID_SELECTOR);
        }

        $exists = FolioRoutingRule::query()
            ->where('reservation_id', $reservation->id)
            ->where('reservation_unit_id', $reservationUnitId)
            ->where('category', $category?->value)
            ->where('transaction_code_id', $transactionCodeId)
            ->exists();

        if ($exists) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_RULE_EXISTS);
        }

        $rule = FolioRoutingRule::query()->create([
            'reservation_id' => $reservation->id,
            'reservation_unit_id' => $reservationUnitId,
            'category' => $category,
            'transaction_code_id' => $transactionCodeId,
            'target_folio_id' => $targetFolio->id,
            'source' => $source,
        ]);

        return RoutingRuleResult::created($rule);
    }

    public function manual(
        User $actor,
        Reservation $reservation,
        Folio $targetFolio,
        ?int $reservationUnitId = null,
        ?TransactionCategory $category = null,
        ?int $transactionCodeId = null,
    ): RoutingRuleResult {
        if (! $this->staffProperties->mayWorkAt($actor, $reservation->property_id)) {
            return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_INVALID_TARGET);
        }

        return DB::transaction(function () use ($actor, $reservation, $targetFolio, $reservationUnitId, $category, $transactionCodeId): RoutingRuleResult {
            $locked = Folio::query()
                ->where('property_id', $reservation->property_id)
                ->lockForUpdate()
                ->find($targetFolio->id);

            if (! $locked instanceof Folio || $locked->reservation_id !== $reservation->id) {
                return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_INVALID_TARGET);
            }

            if ($locked->status !== FolioStatus::Open) {
                return RoutingRuleResult::refused(RoutingRuleResult::REFUSAL_TARGET_FOLIO_NOT_OPEN);
            }

            $result = $this($reservation, $locked, RoutingRuleSource::Manual, $reservationUnitId, $category, $transactionCodeId);

            if (! $result->isRefused()) {
                $propertyId = $reservation->property_id;

                activity()
                    ->performedOn($reservation)
                    ->causedBy($actor)
                    ->event('routing_rule.created')
                    ->withProperties([
                        'property_id' => $propertyId,
                        'routing_rule_id' => $result->rule?->id,
                        'reservation_unit_id' => $reservationUnitId,
                        'category' => $category?->value,
                        'transaction_code_id' => $transactionCodeId,
                        'target_folio_id' => $locked->id,
                    ])
                    ->tap(static function (Activity $activity) use ($propertyId): void {
                        $activity->property_id = $propertyId;
                    })
                    ->log('Routing rule added');
            }

            return $result;
        });
    }
}
