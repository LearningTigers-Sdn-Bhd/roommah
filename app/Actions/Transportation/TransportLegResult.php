<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Models\Transportation\UnitTransportLeg;

final readonly class TransportLegResult
{
    /**
     * @param  bool  $oldChargePosted  The leg's old charge was already posted, so it stays. Reverse it on the folio if needed.
     */
    public function __construct(public ?UnitTransportLeg $leg, public bool $oldChargePosted) {}
}
