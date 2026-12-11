<?php

declare(strict_types=1);

use Tests\Support\PhpFileInspector;

test('every file in app declares strict types', function () {
    $violations = [];

    foreach (PhpFileInspector::phpFilesIn('app') as $filePath) {
        if (! PhpFileInspector::hasStrictTypes($filePath)) {
            $violations[] = PhpFileInspector::relativePath($filePath);
        }
    }

    expect($violations)->toBeEmpty(
        'Files missing declare(strict_types=1): '.implode(', ', $violations),
    );
});

test('env() is never called outside config', function () {
    $violations = [];

    foreach (['app', 'routes', 'database'] as $dir) {
        foreach (PhpFileInspector::phpFilesIn($dir) as $filePath) {
            if (in_array('env', PhpFileInspector::functionCalls($filePath), true)) {
                $violations[] = PhpFileInspector::relativePath($filePath);
            }
        }
    }

    expect($violations)->toBeEmpty(
        'env() called outside config/: '.implode(', ', $violations),
    );
});

test('controllers do not use DB directly', function () {
    $violations = [];

    foreach (PhpFileInspector::phpFilesIn('app/Http/Controllers') as $filePath) {
        foreach (PhpFileInspector::referencedClasses($filePath) as $className) {
            if (in_array($className, [
                'DB',
                'Illuminate\\Support\\Facades\\DB',
                'Illuminate\\Database\\DatabaseManager',
            ], true)) {
                $violations[] = PhpFileInspector::relativePath($filePath);

                break;
            }
        }
    }

    expect($violations)->toBeEmpty(
        'Controllers using DB directly: '.implode(', ', $violations),
    );
});

test('actions and services do not call app() or resolve()', function () {
    $violations = [];

    foreach (['app/Actions', 'app/Services'] as $dir) {
        foreach (PhpFileInspector::phpFilesIn($dir) as $filePath) {
            $calls = PhpFileInspector::functionCalls($filePath);

            if (in_array('app', $calls, true) || in_array('resolve', $calls, true)) {
                $violations[] = PhpFileInspector::relativePath($filePath);
            }
        }
    }

    expect($violations)->toBeEmpty(
        'Actions or Services calling app()/resolve(): '.implode(', ', $violations),
    );
});

test('models do not use actions', function () {
    $violations = [];

    foreach (PhpFileInspector::phpFilesIn('app/Models') as $filePath) {
        foreach (PhpFileInspector::referencedClasses($filePath) as $className) {
            if (str_starts_with($className, 'App\\Actions\\')) {
                $violations[] = sprintf(
                    '%s -> %s',
                    PhpFileInspector::relativePath($filePath),
                    $className,
                );
            }
        }
    }

    expect($violations)->toBeEmpty(
        'Models referencing Actions: '.implode('; ', $violations),
    );
});
