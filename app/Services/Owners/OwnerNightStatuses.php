<?php

declare(strict_types=1);

namespace App\Services\Owners;

/**
 * The unit statuses whose nights count for owners: Confirmed, Checked in and Checked out. Cancelled and No-show are
 * left out. Costs, revenue, the portal and forecasts all read this one list.
 */
final class OwnerNightStatuses
{
    /** @var list<string> */
    public const array VISIBLE = ['confirmed', 'checked_in', 'checked_out'];
}
