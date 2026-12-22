<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Models\AiAssistant\AiThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Ends a chat, so the guest's next message starts a new one with no history. A waiting handover is resolved too. */
final class CloseChat
{
    public function __construct(private readonly ResolveChat $resolve) {}

    public function __invoke(User $actor, AiThread $thread): void
    {
        DB::transaction(function () use ($actor, $thread): void {
            $locked = AiThread::query()->where('property_id', $thread->property_id)->lockForUpdate()->findOrFail($thread->id);
            if ($locked->closed_at !== null) {
                return;
            }

            ($this->resolve)($actor, $locked);
            AiThread::query()->whereKey($locked->id)->update(['closed_at' => now()]);
        });
    }
}
