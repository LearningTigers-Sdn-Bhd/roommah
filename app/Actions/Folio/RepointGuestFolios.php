<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Folio\Folio;
use App\Models\Guests\Guest;

/**
 * Repoints folios paid by a merged guest to the surviving guest within the same property.
 */
final class RepointGuestFolios
{
    /**
     * @return array{folios: int}
     */
    public function __invoke(Guest $survivor, Guest $merged): array
    {
        $folios = Folio::query()
            ->where('property_id', $survivor->property_id)
            ->where('payer_guest_id', $merged->id)
            ->update(['payer_guest_id' => $survivor->id]);

        return ['folios' => $folios];
    }
}
