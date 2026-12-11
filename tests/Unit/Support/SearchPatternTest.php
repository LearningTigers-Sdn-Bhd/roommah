<?php

declare(strict_types=1);

use App\Support\SearchPattern;

test('escapes wildcard and escape characters for LIKE queries', function () {
    expect(SearchPattern::escape('100% off_now\\end'))
        ->toBe('100\\% off\\_now\\\\end');
});

test('builds contains and startsWith patterns safely', function () {
    expect(SearchPattern::contains('  50%_test\\  '))->toBe('%50\\%\\_test\\\\%')
        ->and(SearchPattern::startsWith('  RM_01% '))->toBe('RM\\_01\\%%');
});
