<?php

declare(strict_types=1);

namespace App\Data\AiAssistant;

use App\Models\AiAssistant\AiTurn;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChatTurnData extends Data
{
    public function __construct(public int $id, public ?string $message, public ?string $reply, public string $at, public string $outcome) {}

    public static function forTurn(AiTurn $turn): self
    {
        return new self($turn->id, $turn->guest_text, $turn->reply, $turn->created_at->toIso8601String(), $turn->outcome->value);
    }
}
