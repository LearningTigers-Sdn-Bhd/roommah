<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\Platform\SupportReason;
use App\Exceptions\ActionRefused;
use App\Models\Platform\SupportAccessSession;
use App\Models\Property\Property;
use App\Models\User;
use App\Notifications\Onboarding\SupportAccessStarted;
use App\Services\Notifications\NotificationRecipients;
use App\Services\Onboarding\SupportAccess;
use Illuminate\Support\Facades\DB;

final class StartSupportAccess
{
    public const int MINUTES = 30;

    public function __construct(
        private readonly SupportAccess $access,
        private readonly RecordSupportAccess $audit,
        private readonly EndSupportAccess $end,
        private readonly NotificationRecipients $recipients,
    ) {}

    public function __invoke(User $actor, Property $property, int $staffId, SupportReason $reason, ?string $note = null): SupportAccessSession
    {
        return DB::transaction(function () use ($actor, $property, $staffId, $reason, $note): SupportAccessSession {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            if (! $this->access->isAllowed($actor, $locked)) {
                throw ActionRefused::because(__('Support access requires owner consent, an active property and confirmed two-factor authentication.'), 'support_access_refused', 403);
            }

            $staff = $this->access->availableStaff($locked, $actor)->findOrFail($staffId);
            $owners = $this->recipients->owners($locked);
            if ($owners->isEmpty()) {
                throw ActionRefused::because(__('Support access needs an active Owner to receive the notice.'), 'support_owner_unavailable');
            }

            $previous = SupportAccessSession::query()->where('actor_id', $actor->id)->whereNull('ended_at')->first();
            if ($previous !== null) {
                ($this->end)($actor, $previous->id, $previous->expires_at->lte(now()) ? 'expired' : 'replaced');
            }

            $session = SupportAccessSession::query()->create([
                'property_id' => $locked->id, 'actor_id' => $actor->id, 'staff_user_id' => $staff->id,
                'reason' => $reason, 'started_at' => now(), 'expires_at' => now()->addMinutes(self::MINUTES),
            ]);
            ($this->audit)($actor, $session, 'started', note: $note);
            foreach ($owners as $owner) {
                $owner->notify(new SupportAccessStarted($locked, $actor));
            }

            return $session;
        });
    }
}
