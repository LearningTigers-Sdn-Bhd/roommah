<?php

declare(strict_types=1);

use App\Integrations\Webhooks\HostResolver;
use App\Integrations\Webhooks\SystemHostResolver;
use App\Models\Companies\CompanyUser;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Platform\AdminTwoFactor;
use App\Services\Webhooks\WebhookUrlGuard;
use App\Support\SearchPattern;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

test('the application resolves the webhook guard without a test DNS binding', function () {
    expect(app(HostResolver::class))->toBeInstanceOf(SystemHostResolver::class);
    $guard = app(WebhookUrlGuard::class);
    expect(fn () => $guard->pinnedAddress('https://127.0.0.1/hook'))->toThrow(RuntimeException::class);
});

test('invites replace recoverable passwords', function () {
    expect(Schema::hasColumn('users', 'temporary_password'))->toBeFalse()
        ->and(StaffInvitation::VALID_HOURS)->toBe(72)
        ->and(CompanyUser::INVITATION_HOURS)->toBe(72)
        ->and(UnitOwnerUser::VALID_HOURS)->toBe(72);
});

test('admin two factor cannot be disabled outside local', function () {
    config(['platform.require_admin_two_factor' => false]);
    expect(app(AdminTwoFactor::class)->isRequired())->toBeTrue();
});

test('strict models require mapped relations', function () {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue()
        ->and(Relation::requiresMorphMap())->toBeTrue()
        ->and(Relation::morphMap())->not->toBeEmpty();
});

test('CI audits dependencies', function () {
    expect(file_get_contents(base_path('.github/workflows/tests.yml')))->toMatch('/^ +run: composer audit$/m');
});

test('search treats SQL wildcards literally', function () {
    expect(SearchPattern::contains(' %_ '))->toBe('%\\%\\_%');
});

test('responses outside local protect sessions and framing', function () {
    $this->get('/')->assertOk()
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");

    $before = $_SERVER['APP_ENV'] ?? null;
    try {
        $_SERVER['APP_ENV'] = 'staging';
        $settings = require config_path('session.php');
        expect((require config_path('app.php'))['debug'])->toBeFalse();
        expect($settings['secure'])->toBeTrue()
            ->and($settings['encrypt'])->toBeTrue()
            ->and($settings['http_only'])->toBeTrue()
            ->and($settings['same_site'])->toBe('lax');
    } finally {
        if ($before === null) {
            unset($_SERVER['APP_ENV']);
        } else {
            $_SERVER['APP_ENV'] = $before;
        }
    }
});

test('malformed login fields reach validation', function () {
    $this->postJson('/login', ['email' => ['wrong'], 'password' => 'invalid'])->assertUnprocessable();
    $this->postJson(route('passkey.login'), ['credential' => ['id' => ['wrong']]])->assertUnprocessable();
});

test('application routes guard staff actions and throttle public requests', function () {
    foreach (Route::getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();
        if (str_starts_with($route->uri(), 'p/')) {
            expect($middleware)->toContain('auth', 'property.access');
            expect(collect($middleware)->contains(fn ($name) => str_starts_with($name, 'can:')))->toBeTrue($route->uri());
        }
        if (in_array('auth', $middleware, true) || ! str_starts_with($route->getActionName(), 'App\\') && ! $route->named('home', 'well-known.passkeys')) {
            continue;
        }

        $resolved = Route::gatherRouteMiddleware($route);
        expect(collect($resolved)->contains(fn ($name) => str_starts_with($name, ThrottleRequests::class.':')))->toBeTrue($route->uri());
    }
});

test('numeric route parameters reject malformed and oversized identifiers', function () {
    foreach (Route::getRoutes() as $route) {
        foreach ($route->parameterNames() as $name) {
            $pattern = $route->wheres[$name] ?? '';
            if (! str_starts_with($route->getActionName(), 'App\\') && ! $route->named('passkey.destroy')) {
                continue;
            }
            if (in_array($name, ['property', 'token', 'code', 'type', 'channel', 'status', 'step', 'email', 'tab', 'slug'], true)) {
                continue;
            }
            expect($pattern)->not->toBeEmpty($route->uri());
            if (! str_contains($pattern, '[0-9]') || $name === 'month') {
                continue;
            }
            foreach (['abc', '99999999999999999999', '1e99999999', '9999999999999999999'] as $bad) {
                expect(preg_match("~^(?:$pattern)$~D", $bad))->toBe(0, $route->uri());
            }
        }
    }
});

test('production logs a lazy load instead of failing the request', function () {
    $this->app->detectEnvironment(fn (): string => 'production');
    (new ReflectionMethod(AppServiceProvider::class, 'configureDefaults'))->invoke(new AppServiceProvider($this->app));
    Log::spy();
    User::factory()->count(2)->create();

    try {
        expect(User::query()->get()->first()->roles)->toBeEmpty();
    } finally {
        Model::handleLazyLoadingViolationUsing(null);
    }

    Log::shouldHaveReceived('warning')->once()->with('Lazy loading violation', Mockery::on(fn (array $context): bool => $context['relation'] === 'roles'));
});
