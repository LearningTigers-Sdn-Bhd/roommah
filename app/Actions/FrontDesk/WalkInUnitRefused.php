<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use RuntimeException;

final class WalkInUnitRefused extends RuntimeException
{
    public function __construct(public readonly WalkInUnitResult $unit)
    {
        parent::__construct((string) $unit->refusal);
    }
}
