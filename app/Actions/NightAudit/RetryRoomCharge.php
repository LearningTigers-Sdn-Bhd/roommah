<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Actions\Folio\PostingResult;
use App\Actions\Folio\PostRoomCharges;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\Folio\FolioLine;
use App\Models\NightAudit\NightAuditException;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\User;
use App\Services\NightAudit\AuditGate;
use Illuminate\Support\Facades\DB;

final class RetryRoomCharge
{
    public const string REFUSAL_EXCEPTION_NOT_RETRIED = 'exception_not_retried';

    public function __construct(private AuditGate $gate, private PostRoomCharges $postRoomCharges) {}

    public function __invoke(Property $property, User $actor, int $exceptionId): PostingResult
    {
        $this->gate->authorize($property, AuditTrigger::Manual, $actor, false, null);

        if (! $this->gate->allows($property, $actor, PermissionEnum::ReservationsManage)) {
            throw ActionRefused::because(__('You do not have permission to retry this room charge.'), 'audit_forbidden', 403);
        }

        return DB::transaction(function () use ($property, $actor, $exceptionId): PostingResult {
            $exception = NightAuditException::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($exceptionId);

            if ($exception->resolved_at !== null || $exception->type !== AuditExceptionType::RoomCharge || $exception->reservation_unit_id === null) {
                return PostingResult::refused(self::REFUSAL_EXCEPTION_NOT_RETRIED);
            }

            $unit = ReservationUnit::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($exception->reservation_unit_id);

            if (! $unit->unitIsCheckedIn() && ! $unit->unitIsCheckedOut()) {
                return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
            }

            $date = $exception->audit->businessDate->date;
            $night = $unit->nights()->where('date', $date->toDateString())->first();

            if ($night === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NIGHT_NOT_FOUND);
            }

            // A genuine replay does not need a writable ledger date.
            $original = FolioLine::query()->where('property_id', $property->id)->where('idempotency_key', 'night:'.$night->id)->first();

            if ($original !== null) {
                if (! $this->matchesNight($original, $night)) {
                    return PostingResult::refused(PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID);
                }

                $result = PostingResult::replayed([$original, ...$original->children()->orderBy('id')->get()->all()]);
            } else {
                $result = ($this->postRoomCharges)($actor, $unit, $date);

                if ($result->refusal !== null) {
                    return PostingResult::refused(RecordAuditException::safeCode($result->refusal));
                }

                if ($result->replayed && ! $this->matchesNight($result->line(), $night)) {
                    return PostingResult::refused(PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID);
                }
            }

            $exception->update(['resolved_at' => now(), 'resolved_by' => $actor->id]);

            activity()
                ->performedOn($unit->reservation)
                ->causedBy($actor)
                ->event('reservation.room_charge_retried')
                ->withProperties([
                    'property_id' => $property->id,
                    'reservation_unit_id' => $unit->id,
                    'night_audit_exception_id' => $exception->id,
                    'night' => $date->toDateString(),
                    'replayed' => $result->replayed,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Room charge retried');

            return $result;
        });
    }

    private function matchesNight(?FolioLine $line, UnitNight $night): bool
    {
        return $line !== null
            && $line->idempotency_key === 'night:'.$night->id
            && $line->source_type === $night->getMorphClass()
            && $line->source_id === $night->id
            && $line->kind === TransactionKind::Charge
            && $line->parent_line_id === null
            && $line->reversal_of_id === null
            && $line->service_date->toDateString() === $night->date->toDateString();
    }
}
