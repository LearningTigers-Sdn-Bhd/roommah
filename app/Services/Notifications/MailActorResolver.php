<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\MailActorType;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;

/**
 * Resolves who triggered an outgoing email. For queued mail, hidden Context
 * carries the actor from the originating request into the worker.
 *
 * @phpstan-type MailActor array{type: string, user_id: int|null, property_id: int|null}
 */
final class MailActorResolver
{
    public const string CONTEXT_KEY = 'mail_actor';

    public const string PROPERTY_CONTEXT_KEY = 'mail_property_id';

    /**
     * @return MailActor
     */
    public function current(): array
    {
        $actor = $this->fromContextOrRequest();
        $propertyId = Context::getHidden(self::PROPERTY_CONTEXT_KEY);

        if (is_int($propertyId)) {
            return [
                'type' => $actor['type'],
                'user_id' => $actor['user_id'],
                'property_id' => $propertyId,
            ];
        }

        return $actor;
    }

    /**
     * @return MailActor
     */
    public function fromRequest(): array
    {
        $request = request();
        $user = Auth::user();
        $property = $request->route('property');
        $propertyId = $property instanceof Property ? $property->id : null;

        if ($user instanceof User) {
            return [
                'type' => $user->isPlatformAdmin() ? MailActorType::Admin->value : MailActorType::Property->value,
                'user_id' => $user->id,
                'property_id' => $propertyId,
            ];
        }

        return [
            'type' => MailActorType::System->value,
            'user_id' => null,
            'property_id' => $propertyId,
        ];
    }

    /**
     * @return MailActor
     */
    private function fromContextOrRequest(): array
    {
        $actor = Context::getHidden(self::CONTEXT_KEY);

        if (! is_array($actor) || ! is_string($actor['type'] ?? null)) {
            return $this->fromRequest();
        }

        return [
            'type' => $actor['type'],
            'user_id' => is_int($actor['user_id'] ?? null) ? $actor['user_id'] : null,
            'property_id' => is_int($actor['property_id'] ?? null) ? $actor['property_id'] : null,
        ];
    }
}
