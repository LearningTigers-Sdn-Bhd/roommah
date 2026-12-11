<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Models\Accounts\EmailOtp;
use App\Models\User;
use App\Notifications\Accounts\NewDeviceCodeNotification;
use App\Services\Accounts\DeviceDescriber;
use App\Services\Accounts\NewDeviceCodes;
use App\Services\Accounts\VisitorLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

final class SendNewDeviceCode
{
    public function __construct(
        private readonly NewDeviceCodes $codes,
        private readonly DeviceDescriber $devices,
        private readonly VisitorLocation $location,
    ) {}

    public function __invoke(User $user, Request $request): bool
    {
        if ($this->codes->secondsUntilResend($user) > 0) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        EmailOtp::query()->upsert(
            [[
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(NewDeviceCodes::VALID_MINUTES),
                'created_at' => now(),
            ]],
            ['user_id'],
            ['code_hash', 'attempts', 'expires_at', 'created_at'],
        );

        $user->notify(new NewDeviceCodeNotification(
            code: $code,
            device: $this->devices->label($request->userAgent()),
            ipAddress: $request->ip(),
            place: $this->location->label($request),
        ));

        return true;
    }
}
