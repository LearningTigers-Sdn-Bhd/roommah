<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\RedirectIfTwoFactorOrNewDevice;
use App\Models\BookingEngine\BookingClient;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

final class RateLimitingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('public-web', static fn (Request $request): Limit => in_array('auth', $request->route()?->gatherMiddleware() ?? [], true)
            ? Limit::none()
            : Limit::perMinute(180)->by((string) $request->ip()));

        RateLimiter::for('two-factor', function (Request $request): Limit {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $username = $request->input(Fortify::username());
            $throttleKey = Str::transliterate(
                Str::lower(is_string($username) ? $username : '').'|'.$request->ip(),
            );

            return Limit::perMinute(5)->by($throttleKey)->response(function (Request $request, array $headers): never {
                event(new Lockout($request));

                throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
            });
        });

        RateLimiter::for('login-otp', function (Request $request): Limit {
            $key = $request->session()->get(RedirectIfTwoFactorOrNewDevice::SESSION_USER_KEY, $request->ip());

            return Limit::perMinute(10)->by('login-otp:'.$key);
        });

        RateLimiter::for('passkeys', function (Request $request): Limit {
            return Limit::perMinute(10)->by(
                (is_string($request->input('credential.id')) ? $request->input('credential.id') : $request->session()->getId()).'|'.$request->ip(),
            );
        });

        // The booking API: a busy hotel must not slow other microsites, so the limit counts per token and property.
        RateLimiter::for('api-token', function (Request $request): Limit {
            $client = $request->attributes->get('booking_client');
            $scope = $request->route('code') ?? $request->route('slug') ?? 'none';
            $key = $client instanceof BookingClient ? $client->id : $request->ip();

            return Limit::perMinute(120)->by($key.'|'.$scope);
        });

        RateLimiter::for('api-booking-holds', function (Request $request): Limit {
            $client = $request->attributes->get('booking_client');
            $key = $client instanceof BookingClient ? $client->id : $request->ip();

            return Limit::perMinute(30)->by($key.'|'.$request->route('code'));
        });

        RateLimiter::for('guest-registration-card', function (Request $request): Limit {
            return Limit::perMinute(20)->by((string) $request->ip());
        });
    }
}
