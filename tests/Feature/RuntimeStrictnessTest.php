<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Database\Eloquent\Model;

test('models are strict and enforce a morph map outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue();

    expect((new User)->getMorphClass())->toBe('user');

    $unmappedModel = new class extends Model {};

    expect(fn (): string => $unmappedModel->getMorphClass())
        ->toThrow(ClassMorphViolationException::class);
});

test('dates are immutable and the test clock is frozen', function () {
    expect(now())->toBeInstanceOf(CarbonImmutable::class)
        ->and(now()->toIso8601String())->toBe('2026-10-14T12:00:00+00:00');
});

test('sessions default to encrypted and secure cookies outside local and testing', function () {
    expect(config('session.encrypt'))->toBeTrue()
        ->and(config('inertia.testing.ensure_pages_exist'))->toBeFalse();

    $keys = ['APP_ENV', 'SESSION_ENCRYPT', 'SESSION_SECURE_COOKIE'];
    $previous = [];

    foreach ($keys as $key) {
        $previous[$key] = [
            'env' => array_key_exists($key, $_ENV) ? $_ENV[$key] : null,
            'has_env' => array_key_exists($key, $_ENV),
            'server' => array_key_exists($key, $_SERVER) ? $_SERVER[$key] : null,
            'has_server' => array_key_exists($key, $_SERVER),
            'getenv' => getenv($key),
        ];
    }

    try {
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        unset($_ENV['SESSION_ENCRYPT'], $_SERVER['SESSION_ENCRYPT']);
        putenv('SESSION_ENCRYPT');
        unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
        putenv('SESSION_SECURE_COOKIE');

        /** @var array{encrypt: bool, secure: bool} $productionSession */
        $productionSession = require config_path('session.php');

        expect($productionSession['encrypt'])->toBeTrue()
            ->and($productionSession['secure'])->toBeTrue();

        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'local';
        putenv('APP_ENV=local');

        /** @var array{encrypt: bool, secure: bool} $localSession */
        $localSession = require config_path('session.php');

        expect($localSession['encrypt'])->toBeTrue()
            ->and($localSession['secure'])->toBeFalse();
    } finally {
        foreach ($previous as $key => $state) {
            if ($state['has_env']) {
                $_ENV[$key] = $state['env'];
            } else {
                unset($_ENV[$key]);
            }

            if ($state['has_server']) {
                $_SERVER[$key] = $state['server'];
            } else {
                unset($_SERVER[$key]);
            }

            if ($state['getenv'] === false) {
                putenv($key);
            } else {
                putenv("{$key}={$state['getenv']}");
            }
        }
    }
});
