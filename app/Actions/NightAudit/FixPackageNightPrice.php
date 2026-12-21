<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Actions\Folio\PostingResult;
use App\Actions\Reservations\ChangeNightPrice;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\NightAudit\NightAuditException;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\User;
use App\Services\NightAudit\AuditGate;
use App\Services\NightAudit\PackageNightRespread;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Reprices a package stay by its inclusions, then retries the exception's night, in one transaction. Charged
 * nights are corrected through Change price (reversal and new line). A refusal writes nothing.
 */
final class FixPackageNightPrice
{
    public function __construct(
        private AuditGate $gate,
        private PackageNightRespread $respread,
        private RetryRoomCharge $retry,
        private ChangeNightPrice $changePrice,
    ) {}

    public function __invoke(Property $property, User $actor, int $exceptionId): PostingResult
    {
        $this->gate->authorize($property, AuditTrigger::Manual, $actor, false, null);

        if (! $this->gate->allows($property, $actor, PermissionEnum::ReservationsManage)) {
            throw ActionRefused::because(__('You do not have permission to fix this price.'), 'audit_forbidden', 403);
        }

        try {
            return DB::transaction(function () use ($property, $actor, $exceptionId): PostingResult {
                $exception = NightAuditException::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($exceptionId);

                if ($exception->reservation_unit_id !== null) {
                    ReservationUnit::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($exception->reservation_unit_id)
                        ->nights()->orderBy('date')->lockForUpdate()->get();
                }

                $spread = $this->respread->forException($exception);

                if ($spread->refusal !== null) {
                    return PostingResult::refused($spread->refusal);
                }

                if ($spread->needsChangePrice() && ! $this->gate->allows($property, $actor, PermissionEnum::ReservationsChangePrice)) {
                    return PostingResult::refused('change_price_required');
                }

                $changes = $this->reprice($actor, $exception->unit, $spread->nights, $spread->amounts, $spread->chargedNightIds);
                $result = ($this->retry)($property, $actor, $exception->id);

                if ($result->refusal !== null) {
                    throw ActionRefused::because(__('The night could not be charged.'), $result->refusal);
                }

                activity()->performedOn($exception->unit->reservation)->causedBy($actor)
                    ->event('reservation.package_nights_respread')
                    ->withProperties(['property_id' => $property->id, 'reservation_unit_id' => $exception->reservation_unit_id,
                        'night_audit_exception_id' => $exception->id, 'whole_stay' => $spread->wholeStay, 'nights' => $changes])
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log('Package night prices spread again');

                return $result;
            });
        } catch (ActionRefused $refused) {
            return PostingResult::refused($refused->errorCode);
        }
    }

    /**
     * @param  list<UnitNight>  $nights
     * @param  list<Money>  $amounts
     * @param  list<int>  $chargedIds
     * @return list<array{unit_night_id: int, date: string, old_amount: string, new_amount: string, charged: bool}>
     */
    private function reprice(User $actor, ReservationUnit $unit, array $nights, array $amounts, array $chargedIds): array
    {
        $plain = array_keys(array_filter($nights, static fn (UnitNight $night): bool => $night->override_amount === null && ! in_array($night->id, $chargedIds, true)));
        $extras = $this->extras($nights, $amounts, $plain);
        $changes = [];

        foreach ($nights as $index => $night) {
            $amount = $amounts[$index];
            $charged = in_array($night->id, $chargedIds, true);
            $changes[] = ['unit_night_id' => $night->id, 'date' => $night->date->toDateString(), 'old_amount' => $night->amount, 'new_amount' => (string) $amount->getAmount(), 'charged' => $charged];

            if ($charged) {
                $this->correct($actor, $unit, $night, $amount);

                continue;
            }

            $night->forceFill($night->override_amount !== null
                ? ['amount' => (string) $amount->getAmount(), 'override_amount' => (string) $amount->getAmount()]
                : ['amount' => (string) $amount->getAmount(), 'extra_amount' => (string) $extras[$index]->getAmount(), 'base_amount' => (string) $amount->minus($extras[$index])->getAmount()]
            )->save();
        }

        return $changes;
    }

    /**
     * Keeps the stay's extra-person money, shared across the unpriced nights in proportion to their new amounts.
     *
     * @param  list<UnitNight>  $nights
     * @param  list<Money>  $amounts
     * @param  list<int>  $indexes
     * @return array<int, Money>
     */
    private function extras(array $nights, array $amounts, array $indexes): array
    {
        if ($indexes === []) {
            return [];
        }

        $zero = Money::zero($amounts[0]->getCurrency());
        $extra = array_reduce($indexes, static fn (Money $sum, int $index): Money => $sum->plus($nights[$index]->extra_amount), $zero);
        $shares = $extra->isZero() ? array_fill(0, count($indexes), $zero) : $extra->allocate(
            array_map(static fn (int $index): string => (string) $amounts[$index]->getMinorAmount(), $indexes),
            AllocationMode::FloorToLargestRemainder,
        );

        return array_combine($indexes, $shares);
    }

    private function correct(User $actor, ReservationUnit $unit, UnitNight $night, Money $amount): void
    {
        if ($amount->isEqualTo($night->amount)) {
            return;
        }

        $result = ($this->changePrice)($actor, $unit, [$night->id], (string) $amount->getAmount(), __('Package price spread by inclusions'));

        if ($result->refusal !== null) {
            throw ActionRefused::because(__('A charged night could not be corrected.'), $result->refusal);
        }
    }
}
