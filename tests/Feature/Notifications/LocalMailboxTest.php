<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;

test('mailbox route does not exist outside local environment', function () {
    expect(config('mailbox.enabled'))->toBeFalse()
        ->and(Route::has('mailbox.index'))->toBeFalse();

    $this->get('/mailbox')->assertNotFound();
});

test('mailbox config is local-only and stores captured mail in gitignored sqlite under storage', function () {
    expect(config('mailbox.store.driver'))->toBe('sqlite')
        ->and(config('mailbox.store.database.connection'))->toBe('mailbox')
        ->and(config('database.connections.mailbox.driver'))->toBe('sqlite')
        ->and(config('database.connections.mailbox.database'))->toBe(storage_path('app/mailbox/mailbox.sqlite'));

    $ignoreCheck = Process::run(['git', 'check-ignore', 'storage/app/mailbox/mailbox.sqlite']);
    expect($ignoreCheck->successful())->toBeTrue();
});

test('mailbox page answers 200 in local environment with published assets', function () {
    expect(file_exists(public_path('vendor/mailbox/manifest.json')))->toBeTrue();

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle(Illuminate\Http\Request::create('/mailbox', 'GET'));
echo $response->getStatusCode();
$kernel->terminate(Illuminate\Http\Request::create('/mailbox', 'GET'), $response);
PHP;

    $result = Process::env([
        'APP_ENV' => 'local',
        'APP_KEY' => (string) config('app.key'),
        'MAIL_MAILER' => 'mailbox',
        'SESSION_DRIVER' => 'array',
    ])->run(['php', '-r', $script]);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(trim($result->output()))->toBe('200');
});

test('mailbox-for-laravel is dev-only and not hard-referenced by app or config', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['require'])->not->toHaveKey('redberry/mailbox-for-laravel')
        ->and($composer['require-dev'])->toHaveKey('redberry/mailbox-for-laravel');

    $envExample = (string) file_get_contents(base_path('.env.example'));
    expect($envExample)->toContain('MAIL_MAILER=mailbox')
        ->and($envExample)->toContain('MILLIONSEND_BASE_URL=')
        ->and($envExample)->toContain('MILLIONSEND_API_KEY=')
        ->and($envExample)->toContain('MILLIONSEND_WEBHOOK_SECRET=');
});
