<?php

declare(strict_types=1);

namespace App\Data\AiAssistant;

use App\Models\AiAssistant\AiThread;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChatThreadData extends Data
{
    public function __construct(public string $id, public string $place, public bool $waitingForStaff, public ?string $escalatedAt) {}

    public static function forThread(AiThread $thread): self
    {
        return new self($thread->id, $thread->place->value, $thread->escalated_at !== null && $thread->resolved_at === null, $thread->escalated_at?->toIso8601String());
    }
}
