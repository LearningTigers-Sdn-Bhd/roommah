<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Portal\PortalLoginRefusal;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Staff\StaffInvitation;
use App\Models\User;

/**
 * Whether an email may become the portal login of a company at a property. Reads only; the save Action decides.
 */
final class PortalLoginCheck
{
    public function userFor(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }

    /**
     * A login that never accepted an invitation has only the random password it was created with.
     */
    public function needsPassword(User $user): bool
    {
        return ! CompanyUser::query()->where('user_id', $user->id)->whereNotNull('accepted_at')->exists();
    }

    public function refusal(Company $company, string $email): ?PortalLoginRefusal
    {
        $user = $this->userFor($email);

        if ($user === null) {
            return $this->hasOpenStaffInvitation($email) ? PortalLoginRefusal::OtherKindOfAccount : null;
        }

        if (! $user->is_company_user) {
            return PortalLoginRefusal::OtherKindOfAccount;
        }

        if ($user->isDeactivated()) {
            return PortalLoginRefusal::NotAvailable;
        }

        $takenHere = CompanyUser::query()
            ->open()
            ->where('property_id', $company->property_id)
            ->where('user_id', $user->id)
            ->where('company_id', '<>', $company->id)
            ->exists();

        return $takenHere ? PortalLoginRefusal::TakenByOtherCompany : null;
    }

    private function hasOpenStaffInvitation(string $email): bool
    {
        return StaffInvitation::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->exists();
    }
}
