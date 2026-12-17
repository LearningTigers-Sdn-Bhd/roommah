<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Models\AiAssistant\AiConnection;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\AiAssistant\ChatConnections;
use Illuminate\Support\Facades\DB;

final class RotateAiConnection
{
    public function __construct(private readonly ChatConnections $connections) {}

    public function __invoke(Property $property, User $actor, ?int $id, ?string $name, ?string $expiry): ?string
    {
        return DB::transaction(function () use ($property, $actor, $id, $name, $expiry): ?string {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
            if ($name !== null) {
                abort_unless($this->connections->allowed($property), 404);
            }
            if ($id === null) {
                abort_if($name === null, 404);
                $connection = AiConnection::query()->create(['property_id' => $property->id, 'name' => $name]);
                $event = 'created';
            } else {
                $connection = AiConnection::query()->where('property_id', $property->id)->whereNull('revoked_at')->lockForUpdate()->findOrFail($id);
                $connection->tokens()->delete();
                if ($name === null) {
                    $connection->update(['revoked_at' => now()]);
                    $event = 'revoked';
                } else {
                    // Keep the connection ID so ongoing conversations stay with this integration.
                    $connection->update(['name' => $name]);
                    $event = 'rotated';
                }
            }
            activity()->performedOn($property)->causedBy($actor)->event('ai_connection.'.$event)
                ->withProperties(['connection_id' => $connection->id])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Chat API connection '.$event);
            if ($name === null) {
                return null;
            }
            $expiresAt = match ($expiry) {
                'never' => null,
                'year' => now()->addYearNoOverflow(),
                '7','30','90','180' => now()->addDays((int) $expiry),
                default => throw new \InvalidArgumentException('Choose a token lifetime.'),
            };

            return $connection->createToken('AI chat', [AiConnection::ABILITY_CHAT], $expiresAt)->plainTextToken;
        });
    }
}
