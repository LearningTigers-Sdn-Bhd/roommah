<?php

declare(strict_types=1);

namespace App\Enums\Property;

enum OverdueDeparturePolicy: string
{
    case ExtendOneNight = 'extend_one_night';
    case Block = 'block';
}
