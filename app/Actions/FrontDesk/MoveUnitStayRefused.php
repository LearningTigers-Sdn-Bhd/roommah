<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use RuntimeException;

final class MoveUnitStayRefused extends RuntimeException
{
    public function __construct(public readonly AssignmentResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
