<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use RuntimeException;

final class CollectNowRefused extends RuntimeException
{
    public function __construct(public readonly CheckInAndCollectResult $result)
    {
        parent::__construct((string) $result->paymentRefusal);
    }
}
