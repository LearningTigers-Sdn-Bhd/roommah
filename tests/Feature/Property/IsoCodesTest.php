<?php

declare(strict_types=1);

use App\Support\IsoCodes;

test('currencies use the current brick money list', function () {
    expect(IsoCodes::isCurrency('MYR'))->toBeTrue()
        ->and(IsoCodes::isCurrency('JPY'))->toBeTrue()
        ->and(IsoCodes::isCurrency('XAF'))->toBeTrue()
        ->and(IsoCodes::isCurrency('DEM'))->toBeFalse()
        ->and(IsoCodes::isCurrency('KWD'))->toBeFalse()
        ->and(IsoCodes::isCurrency('XAU'))->toBeFalse()
        ->and(IsoCodes::isCurrency('ZZZ'))->toBeFalse();
});
