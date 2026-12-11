<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Models\Accounts\EmailOtp;
use App\Models\User;
use Carbon\CarbonImmutable;

final class NewDeviceCodes
{
    public const int VALID_MINUTES = 15;

    public const int RESEND_SECONDS = 60;

    public const int MAX_ATTEMPTS = 5;

    public function secondsUntilResend(User $user): int
    {
        $sentAt = EmailOtp::query()->whereBelongsTo($user)->value('created_at');

        if ($sentAt === null) {
            return 0;
        }

        $sentAtDate = $sentAt instanceof CarbonImmutable
            ? $sentAt
            : CarbonImmutable::parse((string) $sentAt);

        return max(0, (int) ceil(now()->diffInSeconds($sentAtDate->addSeconds(self::RESEND_SECONDS), false)));
    }
}
