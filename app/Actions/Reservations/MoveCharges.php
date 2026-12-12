<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\MoveChargesResult;
use App\Actions\Folio\PostingResult;
use App\Actions\Folio\TransferLines;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

/**
 * Moves selected posted charge trees to a target Open folio and optionally creates future routing rules
 * in a single atomic transaction. Any invalid selection rolls back the entire change.
 */
final class MoveCharges
{
    public function __construct(
        private TransferLines $transferLines,
        private CreateRoutingRule $createRoutingRule,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<int>  $lineIds
     * @param  list<array{reservation_unit_id?: int|null, category?: string|null, transaction_code_id?: int|null}>  $futureRules
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        Folio $target,
        array $lineIds,
        array $futureRules = [],
    ): MoveChargesResult {
        if (! $this->staffProperties->mayWorkAt($actor, $reservation->property_id)) {
            return MoveChargesResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $uniqueLineIds = array_values(array_unique($lineIds));

        if ($uniqueLineIds === [] && $futureRules === []) {
            return MoveChargesResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
        }

        if (count($uniqueLineIds) > TransferLines::MAX_LINES) {
            return MoveChargesResult::refused(PostingResult::REFUSAL_TOO_MANY_LINES);
        }

        try {
            return DB::transaction(function () use ($actor, $reservation, $target, $uniqueLineIds, $futureRules): MoveChargesResult {
                $lockedTarget = Folio::query()
                    ->where('property_id', $reservation->property_id)
                    ->where('reservation_id', $reservation->id)
                    ->lockForUpdate()
                    ->find($target->id);

                if (! $lockedTarget instanceof Folio) {
                    return MoveChargesResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
                }

                if ($lockedTarget->status !== FolioStatus::Open) {
                    return MoveChargesResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }

                $copied = [];

                if ($uniqueLineIds !== []) {
                    $lines = array_values(FolioLine::query()
                        ->where('property_id', $reservation->property_id)
                        ->whereIn('id', $uniqueLineIds)
                        ->orderBy('id')
                        ->get()
                        ->all());

                    if (count($lines) !== count($uniqueLineIds)) {
                        throw ActionRefused::because('One or more selected lines do not exist.', PostingResult::REFUSAL_TRANSFER_INVALID);
                    }

                    $transfer = ($this->transferLines)($actor, $lines, $lockedTarget);

                    if ($transfer->isRefused()) {
                        throw ActionRefused::because($transfer->message ?? '', (string) $transfer->refusal);
                    }

                    $copied = $transfer->lines;
                }

                $rules = [];

                foreach ($futureRules as $ruleSpec) {
                    $category = isset($ruleSpec['category']) && $ruleSpec['category'] !== ''
                        ? TransactionCategory::from($ruleSpec['category'])
                        : null;
                    $ruleResult = $this->createRoutingRule->manual(
                        actor: $actor,
                        reservation: $reservation,
                        targetFolio: $lockedTarget,
                        reservationUnitId: $ruleSpec['reservation_unit_id'] ?? null,
                        category: $category,
                        transactionCodeId: $ruleSpec['transaction_code_id'] ?? null,
                    );

                    if ($ruleResult->isRefused()) {
                        throw ActionRefused::because('', (string) $ruleResult->refusal);
                    }

                    if ($ruleResult->rule !== null) {
                        $rules[] = $ruleResult->rule;
                    }
                }

                $propertyId = $reservation->property_id;

                activity()
                    ->performedOn($reservation)
                    ->causedBy($actor)
                    ->event('folio.charges_moved')
                    ->withProperties([
                        'property_id' => $propertyId,
                        'target_folio_id' => $lockedTarget->id,
                        'moved_line_count' => count($uniqueLineIds),
                        'created_rule_count' => count($rules),
                    ])
                    ->tap(static function (Activity $activity) use ($propertyId): void {
                        $activity->property_id = $propertyId;
                    })
                    ->log('Charges moved');

                return MoveChargesResult::moved($copied, $rules);
            });
        } catch (ActionRefused $refused) {
            return MoveChargesResult::refused($refused->errorCode, $refused->getMessage());
        }
    }
}
