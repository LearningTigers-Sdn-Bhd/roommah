<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Models\NightAudit\NightAudit;
use App\Services\NightAudit\AuditOwnership;

interface AuditSnapshot
{
    public function __invoke(NightAudit $audit, AuditOwnership $owner): void;

    public function exists(NightAudit $audit): bool;
}
