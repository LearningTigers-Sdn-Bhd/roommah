<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Enums\DoorLocks\PasscodeStatus;
use App\Enums\Staff\PermissionEnum;
use App\Integrations\Ttlock\TtlockFailure;
use App\Models\DoorLocks\DoorPasscode;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Notifications\DoorLocks\DoorPasscodeNeedsAttention;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use LogicException;

final class RecordPasscodeState
{
    public function __construct(private NotificationRecipients $recipients) {}

    public function __invoke(DoorPasscode $pin, PasscodeStatus $next, ?TtlockFailure $failure = null, ?int $remoteId = null): void
    {
        $previous = $pin->status;
        if (! $previous->canTransitionTo($next) && $previous !== $next) {
            throw new LogicException('Invalid door passcode transition.');
        }

        $pin->status = $next;
        $pin->failure = $failure?->getMessage();
        $pin->retryable = $failure !== null && $failure->retryable;
        $pin->provider_passcode_id = $remoteId ?? $pin->provider_passcode_id;
        if (in_array($next, [PasscodeStatus::Revoked, PasscodeStatus::Expired], true)) {
            $pin->code = null;
        }

        if (! $pin->isDirty()) {
            return;
        }

        $pin->save();
        activity()->performedOn($pin)->event('door-locks.passcode-'.$next->value)
            ->withProperties(['reservation_unit_id' => $pin->reservation_unit_id, 'door_lock_id' => $pin->door_lock_id])
            ->tap(static function (Activity $activity) use ($pin): void {
                $activity->property_id = $pin->property_id;
            })->log('Door PIN status changed');

        if ($previous !== $next && in_array($next, [PasscodeStatus::Failed, PasscodeStatus::RevocationFailed], true)) {
            DB::afterCommit(fn () => $this->alert($pin, $next === PasscodeStatus::RevocationFailed));
        }
    }

    private function alert(DoorPasscode $pin, bool $removal): void
    {
        $property = Property::query()->findOrFail($pin->property_id);
        Notification::send($this->recipients->forPermission($property, PermissionEnum::SettingsManage), new DoorPasscodeNeedsAttention($pin->property_id, $pin->id, $removal));
    }
}
