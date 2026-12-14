<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\PartnerInvitation;
use Illuminate\Database\Eloquent\Builder;

final class PartnerInvitationLookup
{
    public function __invoke(string $token): ?PartnerInvitation
    {
        return PartnerInvitation::query()->where('token_hash', hash('sha256', $token))
            ->whereNull('closed_at')->where('expires_at', '>', now()->toIso8601String())
            ->whereHas('partner', static fn (Builder $partner) => $partner->where('status', PartnerStatus::Invited))
            ->with('partner')->first();
    }
}
