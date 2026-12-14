<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Models\AiAssistant\AiThread;

final class ResolveChat
{
    public function __invoke(AiThread $thread): void
    {
        AiThread::query()->where('property_id', $thread->property_id)->whereKey($thread->id)
            ->whereNotNull('escalated_at')->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }
}
