<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Models\AiAssistant\AiThread;
use App\Models\User;

final class ResolveChat
{
    public function __invoke(User $actor, AiThread $thread): void
    {
        AiThread::query()->where('property_id', $thread->property_id)->whereKey($thread->id)
            ->whereNotNull('escalated_at')->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'resolved_by' => $actor->id]);
    }
}
