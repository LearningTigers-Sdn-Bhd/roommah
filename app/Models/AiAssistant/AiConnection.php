<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\Contracts\HasApiTokens as HasApiTokensContract;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['property_id', 'name', 'revoked_at'])]
final class AiConnection extends Model implements HasApiTokensContract
{
    use HasApiTokens;

    public const string ABILITY_CHAT = 'ai:chat';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['revoked_at' => 'immutable_datetime'];
    }
}
