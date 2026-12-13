<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Data\FrontDesk\GroupCheckOutResult;
use RuntimeException;

/**
 * Thrown inside CheckOutGroup's database transaction to roll back all partial ledger or stay changes on refusal.
 */
final class GroupCheckOutRefused extends RuntimeException
{
    public function __construct(public readonly GroupCheckOutResult $result)
    {
        parent::__construct($result->refusal ?? 'group_check_out_refused');
    }
}
