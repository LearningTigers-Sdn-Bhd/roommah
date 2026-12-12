<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use App\Models\Folio\Folio;

/**
 * Contract for downstream modules (such as E-Invoicing in Phase 21) to prevent
 * reopening a closed folio once an external fiscal document has locked it.
 */
interface FolioLock
{
    /**
     * Return a human-readable reason why the folio cannot be reopened, or null when unlocked.
     */
    public function lockReason(Folio $folio): ?string;
}
