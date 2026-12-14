<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use App\Enums\AiAssistant\AiOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $property_id
 * @property string $ai_thread_id
 * @property string|null $guest_text
 * @property string|null $reply
 * @property CarbonImmutable $created_at
 * @property AiOutcome $outcome
 * @property string|null $request_fingerprint
 */
#[Fillable(['property_id', 'ai_thread_id', 'guest_text', 'reply', 'created_at', 'outcome', 'model', 'input_tokens', 'cached_input_tokens', 'output_tokens', 'cost_micros', 'request_key', 'request_fingerprint'])]
#[Hidden(['guest_text', 'reply', 'request_key', 'request_fingerprint'])]
final class AiTurn extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['guest_text' => 'encrypted', 'reply' => 'encrypted', 'created_at' => 'immutable_datetime', 'outcome' => AiOutcome::class];
    }

    /** @return HasMany<AiTurnTool, $this> */
    public function tools(): HasMany
    {
        return $this->hasMany(AiTurnTool::class);
    }
}
