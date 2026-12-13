<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use RuntimeException;

final class UnitStayRefused extends RuntimeException
{
    public function __construct(public readonly UnitStayResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
