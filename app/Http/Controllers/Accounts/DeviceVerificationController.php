<?php

declare(strict_types=1);

namespace App\Http\Controllers\Accounts;

use App\Actions\Accounts\ConfirmNewDeviceSignIn;
use App\Actions\Accounts\SendNewDeviceCode;
use App\Actions\Fortify\RedirectIfTwoFactorOrNewDevice;
use App\Data\Accounts\DeviceVerificationData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounts\VerifyDeviceRequest;
use App\Models\User;
use App\Services\Accounts\NewDeviceCodes;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\LoginResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class DeviceVerificationController extends Controller
{
    public function show(Request $request, NewDeviceCodes $codes): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        return Inertia::render('auth/verify-device', [...(new DeviceVerificationData(
            email: $this->maskedEmail($user->email),
            resendInSeconds: $codes->secondsUntilResend($user),
        ))->toArray(), 'initialPassword' => $user->initial_password_expires_at !== null]);
    }

    public function store(
        VerifyDeviceRequest $request,
        ConfirmNewDeviceSignIn $confirmNewDeviceSignIn,
        LoginResponse $loginResponse,
    ): HttpResponse {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        $remember = (bool) $request->session()->get(RedirectIfTwoFactorOrNewDevice::SESSION_REMEMBER_KEY, false);
        $code = (string) $request->validated('code');

        if (! $confirmNewDeviceSignIn($user, $code, $remember, $request)) {
            throw ValidationException::withMessages([
                'code' => __('This code is wrong or has expired. Check the latest email or send a new code.'),
            ]);
        }

        $request->session()->forget([
            RedirectIfTwoFactorOrNewDevice::SESSION_INITIAL_KEY,
            RedirectIfTwoFactorOrNewDevice::SESSION_USER_KEY,
            RedirectIfTwoFactorOrNewDevice::SESSION_REMEMBER_KEY,
        ]);

        return $loginResponse->toResponse($request);
    }

    public function resend(Request $request, SendNewDeviceCode $sendNewDeviceCode): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return to_route('login');
        }

        if (! $sendNewDeviceCode($user, $request)) {
            Toast::error(__('Wait a minute before asking for another code.'));

            return back();
        }

        Toast::success(__('A new code is on its way.'));

        return back();
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(RedirectIfTwoFactorOrNewDevice::SESSION_USER_KEY);

        $user = is_int($id) ? User::query()->find($id) : null;

        if ($user === null || $user->initial_password_expires_at?->isPast()) {
            return null;
        }

        // Completing setup or resetting the password invalidates any other pending setup challenge.
        $initial = $request->session()->get(RedirectIfTwoFactorOrNewDevice::SESSION_INITIAL_KEY, false);

        return $initial === ($user->initial_password_expires_at !== null) ? $user : null;
    }

    private function maskedEmail(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2) + [1 => ''];

        return Str::substr($name, 0, 1).'***@'.$domain;
    }
}
