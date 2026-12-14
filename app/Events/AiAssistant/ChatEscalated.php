<?php

declare(strict_types=1);

namespace App\Events\AiAssistant;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class ChatEscalated implements ShouldDispatchAfterCommit
{
    public function __construct(public int $propertyId, public string $threadId) {}
}
