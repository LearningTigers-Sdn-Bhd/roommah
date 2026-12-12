<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Models\Folio\Folio;
use App\Services\Folio\Contracts\FolioLock;

/**
 * Default FolioLock implementation before E-Invoicing (Phase 21) binds its lock check.
 */
final class NullFolioLock implements FolioLock
{
    public function lockReason(Folio $folio): ?string
    {
        return null;
    }
}
