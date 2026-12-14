<?php

declare(strict_types=1);

namespace App\Support;

/**
 * An Action result that says whether the write was refused.
 */
interface Refusable
{
    public function isRefused(): bool;
}
