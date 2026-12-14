<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Enums\Companies\CompanyUserStatus;
use App\Models\Companies\CompanyUser;
use Illuminate\Support\Facades\DB;

/**
 * Declines a Pending link from its emailed token, so the property can set the email again.
 */
final class DeclineCompanyLink
{
    public function __invoke(CompanyUser $link, string $token): bool
    {
        return DB::transaction(function () use ($link, $token): bool {
            $locked = CompanyUser::query()->where('property_id', $link->property_id)->lockForUpdate()->findOrFail($link->id);

            if (! $locked->invitationUsable() || ! hash_equals((string) $locked->token_hash, hash('sha256', $token))) {
                return false;
            }

            $locked->forceFill([
                'status' => CompanyUserStatus::Revoked,
                'revoked_at' => now(),
                'token_hash' => null,
                'expires_at' => null,
            ])->save();

            return true;
        });
    }
}
