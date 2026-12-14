<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Models\AiAssistant\AiConnection;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class RotateAiConnection
{
    public function __invoke(Property $property, ?string $name): ?string
    {
        return DB::transaction(static function () use ($property, $name): ?string {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
            $current = AiConnection::query()->where('property_id', $property->id)->whereNull('revoked_at')->first();
            if ($current !== null) {
                $current->update(['revoked_at' => now()]);
                $current->tokens()->delete();
            }

            if ($name === null) {
                return null;
            }

            $connection = AiConnection::query()->create(['property_id' => $property->id, 'name' => $name]);

            return $connection->createToken('AI chat', [AiConnection::ABILITY_CHAT], now()->addYear())->plainTextToken;
        });
    }
}
