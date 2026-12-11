<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Actions\Accounts\SendNewDeviceCode;
use App\Actions\Accounts\TrustDevice;
use App\Models\User;
use App\Services\Accounts\TrustedDevices;
use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\LoginRateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class RedirectIfTwoFactorOrNewDevice extends RedirectIfTwoFactorAuthenticatable
{
    public const string SESSION_USER_KEY = 'login.device.id';

    public const string SESSION_REMEMBER_KEY = 'login.device.remember';

    public function __construct(
        StatefulGuard $guard,
        LoginRateLimiter $limiter,
        private readonly TrustedDevices $trustedDevices,
        private readonly SendNewDeviceCode $sendNewDeviceCode,
        private readonly TrustDevice $trustDevice,
    ) {
        parent::__construct($guard, $limiter);
    }

    /**
     * @param  Request  $request
     * @param  Closure(Request): Response  $next
     */
    public function handle($request, $next): mixed
    {
        /** @var User $user */
        $user = $this->validateCredentials($request);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        if (! $this->trustedDevices->requiresCheck($user)) {
            return $next($request);
        }

        $trusted = $this->trustedDevices->find($user, $request);

        if ($trusted !== null) {
            ($this->trustDevice)($user, $request, $trusted);

            return $next($request);
        }

        ($this->sendNewDeviceCode)($user, $request);

        $request->session()->put([
            self::SESSION_USER_KEY => $user->id,
            self::SESSION_REMEMBER_KEY => $request->boolean('remember'),
        ]);

        return $request->wantsJson()
            ? response()->json(['new_device' => true])
            : redirect()->route('login.otp.show');
    }
}
