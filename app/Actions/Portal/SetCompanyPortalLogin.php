<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Actions\Companies\UpdateCompany;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyUserStatus;
use App\Enums\Portal\PortalLoginOutcome;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Notifications\Portal\CompanyLinkInvitation;
use App\Services\Portal\PortalLoginCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sets, changes or clears a company's one portal login. A new email creates a company login with a hashed,
 * single-use invitation; an existing company login gets a Pending link and an invitation. Nothing is saved when
 * the email is refused. Passwords and raw tokens are never stored or logged.
 */
final class SetCompanyPortalLogin
{
    public function __construct(private PortalLoginCheck $check, private UpdateCompany $updateCompany) {}

    public function updateSettings(User $actor, Company $company, ?string $email, ?int $cutoffDays): PortalLoginOutcome
    {
        return DB::transaction(function () use ($actor, $company, $email, $cutoffDays): PortalLoginOutcome {
            $outcome = $this($actor, $company, $email);
            if ($outcome !== PortalLoginOutcome::Refused) {
                ($this->updateCompany)($actor, $company, ['portal_cancel_cutoff_days' => $cutoffDays]);
            }

            return $outcome;
        });
    }

    public function __invoke(User $actor, Company $company, ?string $email): PortalLoginOutcome
    {
        $normalized = filled($email) ? mb_strtolower(trim((string) $email)) : null;

        return DB::transaction(function () use ($actor, $company, $normalized): PortalLoginOutcome {
            $locked = Company::query()->where('property_id', $company->property_id)->lockForUpdate()->findOrFail($company->id);
            $open = CompanyUser::query()->open()->with('user')->where('company_id', $locked->id)->first();

            // An expired invitation is sent again.
            if ($open instanceof CompanyUser && $open->user?->email === $normalized && ($open->isActive() || $open->invitationUsable())) {
                return PortalLoginOutcome::Unchanged;
            }

            if ($locked->status === CompanyStatus::Suspended && $normalized !== null) {
                return PortalLoginOutcome::Refused;
            }

            if ($normalized === null) {
                if ($open instanceof CompanyUser) {
                    $open->forceFill([
                        'status' => CompanyUserStatus::Revoked,
                        'revoked_at' => now(),
                        'token_hash' => null,
                        'expires_at' => null,
                    ])->save();
                }

                $this->log($actor, $locked, 'company.portal-login-removed', []);

                return PortalLoginOutcome::Removed;
            }

            if ($this->check->refusal($locked, $normalized) !== null) {
                return PortalLoginOutcome::Refused;
            }

            $user = $this->check->userFor($normalized);

            if ($user === null) {
                $user = $this->createLogin($locked, $normalized);
            }

            if ($open instanceof CompanyUser) {
                $open->forceFill([
                    'status' => CompanyUserStatus::Revoked,
                    'revoked_at' => now(),
                    'token_hash' => null,
                    'expires_at' => null,
                ])->save();
            }

            $token = Str::random(48);
            $link = CompanyUser::query()->create([
                'property_id' => $locked->property_id,
                'company_id' => $locked->id,
                'user_id' => $user->id,
                'status' => CompanyUserStatus::Pending,
                'invited_by' => $actor->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(CompanyUser::INVITATION_HOURS),
                'last_sent_at' => now(),
            ]);

            $user->notify(new CompanyLinkInvitation($token, $locked->property->name, $locked->name));

            $this->log($actor, $locked, 'company.portal-login-set', [
                'user_id' => $user->id,
                'outcome' => PortalLoginOutcome::Invited->value,
            ]);

            return PortalLoginOutcome::Invited;
        });
    }

    private function createLogin(Company $company, string $email): User
    {
        $user = new User(['name' => $company->name, 'email' => $email, 'password' => Str::random(64)]);
        $user->forceFill([
            'is_company_user' => true,
            'email_verified_at' => now(),
            // A company login already proves its email through the invitation, so no extra device code.
            'email_device_check' => false,
        ])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(User $actor, Company $company, string $event, array $properties): void
    {
        activity()
            ->performedOn($company)
            ->causedBy($actor)
            ->event($event)
            ->withProperties(['property_id' => $company->property_id, ...$properties])
            ->tap(static function (Activity $activity) use ($company): void {
                $activity->property_id = $company->property_id;
            })
            ->log('Company portal login saved');
    }
}
