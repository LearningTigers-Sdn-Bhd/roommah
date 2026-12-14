<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\NightAudit\NightAudit;
use App\Services\Folio\Contracts\AuditingDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class AuditOwnership implements AuditingDate
{
    public int $propertyId;

    private int $businessDateId;

    private int $auditId;

    private int $attempt;

    private string $token;

    public function __construct(NightAudit $audit)
    {
        $this->propertyId = $audit->property_id;
        $this->businessDateId = $audit->business_date_id;
        $this->auditId = $audit->id;
        $this->attempt = $audit->attempt;
        $this->token = $audit->owner_token;
    }

    public function lockForAudit(NightAudit $audit): BusinessDate
    {
        if ($audit->id !== $this->auditId || $audit->business_date_id !== $this->businessDateId
            || $audit->attempt !== $this->attempt || $audit->owner_token !== $this->token) {
            throw ActionRefused::because(__('This attempt does not own the requested audit.'), 'stale_audit', 409);
        }

        return $this->lockDate($audit->property_id);
    }

    public function lockForProperty(int $propertyId): CarbonImmutable
    {
        return $this->lockDate($propertyId)->date;
    }

    public function lockDate(int $propertyId): BusinessDate
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Audit work requires a transaction.');
        }

        if ($propertyId !== $this->propertyId) {
            throw ActionRefused::because(__('This audit does not own the requested property date.'), 'stale_audit', 409);
        }

        $date = BusinessDate::query()->where('property_id', $propertyId)->where('status', BusinessDateStatus::Auditing->value)
            ->lockForUpdate()->find($this->businessDateId);

        $owned = $date !== null && NightAudit::query()->where('property_id', $propertyId)
            ->where('business_date_id', $this->businessDateId)->whereKey($this->auditId)
            ->where('attempt', $this->attempt)->where('owner_token', $this->token)
            ->where('status', AuditStatus::Running->value)->lockForUpdate()->first() !== null;

        return $owned ? $date
            : throw ActionRefused::because(__('This attempt no longer owns the business date. Refresh the audit panel.'), 'stale_audit', 409);
    }
}
