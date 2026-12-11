<?php

declare(strict_types=1);

use Tests\Support\PhpFileInspector;

test('no file in app exceeds 300 lines', function () {
    $violations = [];

    foreach (PhpFileInspector::phpFilesIn('app') as $filePath) {
        $lines = file($filePath);
        $lineCount = $lines === false ? 0 : count($lines);

        if ($lineCount > 300) {
            $violations[] = sprintf('%s (%d lines)', PhpFileInspector::relativePath($filePath), $lineCount);
        }
    }

    expect($violations)->toBeEmpty(
        'Files over the 300-line limit: '.implode(', ', $violations),
    );
});
