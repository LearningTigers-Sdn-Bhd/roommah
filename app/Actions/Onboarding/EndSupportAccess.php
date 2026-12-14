<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Models\Platform\SupportAccessSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class EndSupportAccess
{
    public function __construct(private readonly RecordSupportAccess $audit) {}

    public function __invoke(User $actor, int $id, string $event = 'ended'): void
    {
        DB::transaction(function () use ($actor, $id, $event): void {
            $session = SupportAccessSession::query()->whereKey($id)->where('actor_id', $actor->id)
                ->whereNull('ended_at')->lockForUpdate()->first();

            if ($session !== null) {
                $session->update(['ended_at' => now()]);
                ($this->audit)($actor, $session, $event);
            }
        });
    }
}
