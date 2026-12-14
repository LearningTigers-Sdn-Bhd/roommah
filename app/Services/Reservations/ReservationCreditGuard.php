<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Staff\PermissionEnum;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Companies\Contracts\CreditLimitCheck;
use Brick\Math\BigDecimal;

/**
 * Checks that a company booking keeps the company under its credit limit. The company row is locked for the
 * whole check-and-write, so two individually affordable bookings cannot both pass when their sum is over the
 * limit. An allowed user may pass with a reason, and the override is logged on the company.
 */
final class ReservationCreditGuard
{
    public const string REFUSAL_CREDIT_LIMIT_EXCEEDED = 'credit_limit_exceeded';

    public const string REFUSAL_CREDIT_OVERRIDE_NOT_ALLOWED = 'credit_override_not_allowed';

    public const string REFUSAL_CREDIT_OVERRIDE_REASON_REQUIRED = 'credit_override_reason_required';

    public function __construct(
        private CreditLimitCheck $creditLimit,
        private CompanyBookedLiability $bookedLiability,
        private ScheduledFolioRows $scheduledRows,
    ) {}

    /**
     * Runs inside the caller's transaction, after the units exist. Returns null when allowed, otherwise the
     * refusal code.
     */
    public function check(User $actor, Reservation $reservation, Company $company, ?string $overrideReason, string $action): ?string
    {
        // Judge against the locked row: the limit the caller read may be stale.
        $company = $this->locked($company->property_id, $company->id);

        if ($company->credit_limit === null) {
            return null;
        }

        $additional = (string) BigDecimal::of($this->bookedLiability->forCompany($company, $reservation->id))
            ->plus($this->ownLiability($reservation, $company))
            ->toScale(2);
        $result = $this->creditLimit->check($company, $additional);

        if ($result->allowed) {
            return null;
        }

        $reason = trim((string) $overrideReason);

        if (! $actor->can(PermissionEnum::CompanyCreditOverride->value)) {
            return self::REFUSAL_CREDIT_OVERRIDE_NOT_ALLOWED;
        }

        if ($reason === '') {
            return self::REFUSAL_CREDIT_OVERRIDE_REASON_REQUIRED;
        }

        $this->creditLimit->recordOverride($actor, $company, $reason, $action, $additional);

        return null;
    }

    /**
     * Locks the booking's company and returns what the booking would still bill it. Zero without a company.
     */
    public function lockedLiability(Reservation $reservation): string
    {
        $current = $reservation->refresh();

        return $current->company_id === null
            ? '0.00'
            : $this->ownLiability($current, $this->locked($current->property_id, $current->company_id));
    }

    /**
     * Checks a change only when it made the booking bill the company more than `$before`.
     */
    public function checkIncrease(User $actor, Reservation $reservation, string $before, ?string $overrideReason, string $action): ?string
    {
        $current = $reservation->refresh();

        if ($current->company_id === null) {
            return null;
        }

        $company = $this->locked($current->property_id, $current->company_id);

        return BigDecimal::of($this->ownLiability($current, $company))->isGreaterThan($before)
            ? $this->check($actor, $current, $company, $overrideReason, $action)
            : null;
    }

    private function locked(int $propertyId, int $companyId): Company
    {
        return Company::query()->where('property_id', $propertyId)->lockForUpdate()->findOrFail($companyId);
    }

    private function ownLiability(Reservation $reservation, Company $company): string
    {
        $folios = Folio::query()
            ->where('property_id', $company->property_id)
            ->where('reservation_id', $reservation->id)
            ->whereIn('type', [FolioType::Master->value, FolioType::ThirdParty->value])
            ->where('status', FolioStatus::Open->value)
            ->where('payer_company_id', $company->id)
            ->pluck('id')
            ->map(intval(...))
            ->all();

        if ($folios === []) {
            return '0.00';
        }

        $projection = $this->scheduledRows->forReservation($reservation->property, $reservation);
        $total = BigDecimal::zero();

        foreach ($folios as $folioId) {
            $total = $total->plus($projection->totalForFolio($folioId, null));
        }

        return (string) $total->toScale(2);
    }
}
