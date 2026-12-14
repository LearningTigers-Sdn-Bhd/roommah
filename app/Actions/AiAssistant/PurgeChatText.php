<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Models\AiAssistant\AiTurn;
use App\Services\AiAssistant\AiUsage;
use Illuminate\Database\Eloquent\Builder;

final class PurgeChatText
{
    public function __invoke(): int
    {
        // Global retention job: keep usage and replay markers, not the conversation text.
        return AiTurn::query()->where('created_at', '<=', AiUsage::retentionCutoff())
            ->where(static fn (Builder $query) => $query->whereNotNull('guest_text')->orWhereNotNull('reply')->orWhereNotNull('request_fingerprint'))
            ->update(['guest_text' => null, 'reply' => null, 'request_fingerprint' => null]);
    }
}
