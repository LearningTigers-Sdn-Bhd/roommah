<?php

declare(strict_types=1);

use App\Exceptions\ActionRefused;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

test('action refusal on web flashes the standard error toast and redirects back', function () {
    Route::middleware('web')->post('/_test/refuse', function (): never {
        throw ActionRefused::because('Room 101 is already occupied. Choose another room.', 'room_occupied', 409);
    });

    $response = $this->from('/dashboard')->post('/_test/refuse');

    $response->assertRedirect('/dashboard');
    $response->assertSessionHas('inertia.flash_data', [
        'toast' => [
            'type' => 'error',
            'message' => 'Room 101 is already occupied. Choose another room.',
        ],
    ]);
});

test('action refusal on api returns the standard json error envelope', function () {
    Route::post('/api/_test/refuse', function (): never {
        throw ActionRefused::because('Room 101 is already occupied. Choose another room.', 'room_occupied', 409);
    });

    $this->postJson('/api/_test/refuse')
        ->assertStatus(409)
        ->assertExactJson([
            'error' => [
                'code' => 'room_occupied',
                'message' => 'Room 101 is already occupied. Choose another room.',
            ],
        ]);
});

test('api exceptions render in the standard error envelope', function () {
    Route::get('/api/_test/unauth', fn () => throw new AuthenticationException);
    Route::get('/api/_test/forbid', fn () => throw new AuthorizationException);
    Route::get('/api/_test/throttle', fn () => throw new ThrottleRequestsException('Slow down'));
    Route::post('/api/_test/validate', fn () => throw ValidationException::withMessages(['email' => ['Email is required.']]));
    Route::get('/api/_test/boom', fn () => throw new RuntimeException('Sensitive database detail'));

    $this->getJson('/api/_test/unauth')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    $this->getJson('/api/_test/forbid')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');

    $this->getJson('/api/_test/missing-route')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    $this->getJson('/api/_test/throttle')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');

    $this->postJson('/api/_test/validate')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_fields')
        ->assertJsonPath('error.fields.email.0', 'Email is required.');

    $this->getJson('/api/_test/boom')
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'server_error')
        ->assertDontSee('Sensitive database detail');
});

test('api keeps the response of a custom rate limit', function () {
    RateLimiter::for('test-limit', fn () => Limit::perMinute(1)->response(
        fn () => response()->json(['custom' => true], 429),
    ));
    Route::get('/api/_test/limited', fn () => 'ok')->middleware('throttle:test-limit');

    $this->getJson('/api/_test/limited')->assertOk();
    $this->getJson('/api/_test/limited')->assertStatus(429)->assertExactJson(['custom' => true]);
});

test('api server errors never show the exception message', function () {
    Route::get('/api/_test/abort', fn () => abort(503, 'Sensitive detail', ['Retry-After' => '60']));

    $this->getJson('/api/_test/abort')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertJsonPath('error.code', 'server_error')
        ->assertDontSee('Sensitive detail');
});

test('web 404 falls back to the laravel page when the errors page does not exist', function () {
    config(['inertia.pages.paths' => [base_path('tests/Support')]]);
    $this->withVite();
    Vite::useHotFile(base_path('tests/no-hot-file'));

    $this->get('/_test/does-not-exist')
        ->assertNotFound()
        ->assertDontSee('data-page', escape: false);
});

test('web 404 renders the inertia errors page with status', function () {
    $pages = storage_path('framework/testing/pages');
    File::ensureDirectoryExists($pages);
    File::put($pages.'/errors.tsx', '');
    config(['inertia.pages.paths' => [$pages]]);

    $this->get('/_test/does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('errors')
            ->where('status', 404),
        );
});

test('inspire command is removed', function () {
    expect(array_key_exists('inspire', Artisan::all()))->toBeFalse();
});
