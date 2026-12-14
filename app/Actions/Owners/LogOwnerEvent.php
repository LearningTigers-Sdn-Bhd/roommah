<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes one activity log entry of the Owners module with its property. Callers pass only safe values: never a full
 * account number, identity number, password or token.
 */
final class LogOwnerEvent
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function __invoke(Model $subject, ?User $actor, int $propertyId, string $event, string $message, array $properties = []): void
    {
        activity()
            ->performedOn($subject)
            ->causedBy($actor)
            ->event($event)
            ->withProperties($properties)
            ->tap(function (Activity $activity) use ($propertyId): void {
                $activity->property_id = $propertyId;
            })
            ->log($message);
    }
}
