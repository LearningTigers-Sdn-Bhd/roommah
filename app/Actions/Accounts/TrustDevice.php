<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\UserTrustedDevice;
use App\Models\User;
use App\Services\Accounts\DeviceDescriber;
use App\Services\Accounts\TrustedDevices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

final class TrustDevice
{
    public function __construct(
        private readonly TrustedDevices $trustedDevices,
        private readonly DeviceDescriber $devices,
    ) {}

    public function __invoke(User $user, Request $request, ?UserTrustedDevice $trusted = null): void
    {
        $token = $this->trustedDevices->token($request) ?? Str::random(40);
        $values = [
            'device_name' => $this->devices->label($request->userAgent()),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(TrustedDevices::TRUST_DAYS),
        ];

        if ($trusted !== null) {
            $trusted->update($values);
        } else {
            UserTrustedDevice::query()->updateOrCreate(
                ['user_id' => $user->id, 'token_hash' => hash('sha256', $token)],
                $values,
            );
        }

        Cookie::queue(Cookie::make(
            TrustedDevices::COOKIE,
            $token,
            TrustedDevices::TRUST_DAYS * 24 * 60,
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }
}
