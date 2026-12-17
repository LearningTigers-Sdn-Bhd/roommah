<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Enums\AiAssistant\AiScope;
use App\Features\AiAssistant;
use App\Models\AiAssistant\AiConnection;
use App\Models\Property\Property;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\PersonalAccessToken;

final class ChatConnections
{
    public function __construct(private readonly AssistantAccess $access) {}

    public function allowed(Property $property): bool
    {
        return Feature::for($property)->active(AiAssistant::class) && $this->access->scopeEnabled($property, AiScope::Api);
    }

    /** @return array<string,mixed> */
    public function for(Property $property): array
    {
        $query = AiConnection::query()->where('property_id', $property->id);
        $rows = (clone $query)->whereNull('revoked_at')->latest('id')
            ->with('tokens:id,tokenable_id,tokenable_type,expires_at,last_used_at')->get();

        return [
            'items' => $rows->map(static function (AiConnection $connection): array {
                /** @var PersonalAccessToken|null $token */
                $token = $connection->tokens->first();

                return [
                    'id' => $connection->id,
                    'name' => $connection->name,
                    'lastUsed' => $token?->last_used_at?->toAtomString(),
                    'expires' => $token?->expires_at?->toAtomString(),
                    'expired' => $token === null || ($token->expires_at?->isPast() ?? false),
                ];
            }),
            'history' => $query->whereNotNull('revoked_at')->latest('revoked_at')->latest('id')->limit(10)->get(['id', 'name', 'revoked_at']),
        ];
    }
}
