<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyUserStatus;
use App\Enums\Property\PropertyStatus;
use App\Models\Companies\CompanyUser;
use App\Models\User;
use App\Services\Portal\PortalLoginCheck;
use Illuminate\Support\Facades\DB;

/**
 * Activates a Pending link from its emailed token. The token works once and for 72 hours. A login that never
 * accepted one sets its password here; any other login must be signed in, so a token never replaces a password.
 */
final class AcceptCompanyLink
{
    public const string REFUSAL_NOT_PENDING = 'not_pending';

    public const string REFUSAL_COMPANY_SUSPENDED = 'company_suspended';

    public const string REFUSAL_PROPERTY_NOT_LIVE = 'property_not_live';

    public const string REFUSAL_ALREADY_LINKED = 'already_linked';

    public const string REFUSAL_SIGN_IN_REQUIRED = 'sign_in_required';

    public const string REFUSAL_PASSWORD_REQUIRED = 'password_required';

    public function __construct(private PortalLoginCheck $check) {}

    public function __invoke(CompanyUser $link, string $token, ?User $signedIn, ?string $password = null): ?string
    {
        return DB::transaction(function () use ($link, $token, $signedIn, $password): ?string {
            $locked = CompanyUser::query()->where('property_id', $link->property_id)
                ->with('company', 'property')->lockForUpdate()->findOrFail($link->id);
            // One login can have pending invitations at different properties. Only the first can set a password.
            $locked->setRelation('user', User::query()->lockForUpdate()->findOrFail($locked->user_id));
            $usable = $locked->invitationUsable() && hash_equals((string) $locked->token_hash, hash('sha256', $token));
            $needsPassword = $usable && $this->check->needsPassword($locked->user);

            $refusal = match (true) {
                ! $usable || $locked->user->isDeactivated() => self::REFUSAL_NOT_PENDING,
                $needsPassword && blank($password) => self::REFUSAL_PASSWORD_REQUIRED,
                ! $needsPassword && $signedIn?->id !== $locked->user_id => self::REFUSAL_SIGN_IN_REQUIRED,
                $locked->company->status === CompanyStatus::Suspended => self::REFUSAL_COMPANY_SUSPENDED,
                $locked->property->status !== PropertyStatus::Live => self::REFUSAL_PROPERTY_NOT_LIVE,
                $this->otherOpenLinkExists($locked) => self::REFUSAL_ALREADY_LINKED,
                default => null,
            };

            if ($refusal !== null) {
                return $refusal;
            }

            if ($needsPassword) {
                $locked->user->forceFill(['password' => $password])->save();
            }

            $locked->forceFill([
                'status' => CompanyUserStatus::Active,
                'accepted_at' => now(),
                'token_hash' => null,
                'expires_at' => null,
            ])->save();

            return null;
        });
    }

    private function otherOpenLinkExists(CompanyUser $link): bool
    {
        return CompanyUser::query()
            ->open()
            ->whereKeyNot($link->id)
            ->where(static fn ($query) => $query
                ->where('company_id', $link->company_id)
                ->orWhere(static fn ($same) => $same
                    ->where('property_id', $link->property_id)
                    ->where('user_id', $link->user_id)))
            ->exists();
    }
}
