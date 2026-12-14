<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property string $ai_thread_id
 * @property string|null $guest_text
 * @property string|null $reply
 * @property CarbonImmutable $created_at
 */
#[Fillable(['property_id', 'ai_thread_id', 'guest_text', 'reply', 'created_at'])]
#[Hidden(['guest_text', 'reply'])]
final class AiTurn extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['guest_text' => 'encrypted', 'reply' => 'encrypted', 'created_at' => 'immutable_datetime'];
    }
}
