<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Models\Platform\Activity;
use App\Models\Platform\SupportAccessSession;
use App\Models\User;

final class RecordSupportAccess
{
    public function __invoke(User $actor, SupportAccessSession $session, string $event, ?string $route = null, ?string $note = null): void
    {
        activity()->causedBy($actor)->event('support.'.$event)
            ->withProperties([
                'actor_name' => $actor->name,
                'support_session_id' => $session->id,
                'staff_user_id' => $session->staff_user_id,
                'reason' => $session->reason->value,
                'route' => $route,
                ...($note === null ? [] : ['note' => $note]),
            ])
            ->tap(static function (Activity $activity) use ($session): void {
                $activity->property_id = $session->property_id;
            })->log('Support access '.$event);
    }
}
