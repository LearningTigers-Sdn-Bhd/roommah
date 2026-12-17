<?php

declare(strict_types=1);

namespace App\Enums\Accounts;

use Carbon\CarbonImmutable;

/**
 * Where the session that a successful sign-in started stands now.
 */
enum SignInSessionStatus: string
{
    case Active = 'active';
    case Idle = 'idle';
    case SignedOut = 'signed_out';
    case Ended = 'ended';

    /** Minutes without a request before an open session counts as idle. */
    public const int IDLE_AFTER_MINUTES = 5;

    /**
     * Signed out wins. Otherwise the last request decides: within 5 minutes is active, within the session lifetime is
     * idle, older has expired. A row that never signed in has no session.
     */
    public static function at(?CarbonImmutable $lastActiveAt, ?CarbonImmutable $signedOutAt, CarbonImmutable $now): ?self
    {
        return match (true) {
            $signedOutAt !== null => self::SignedOut,
            $lastActiveAt === null => null,
            $lastActiveAt->gt($now->subMinutes(self::IDLE_AFTER_MINUTES)) => self::Active,
            $lastActiveAt->gt($now->subMinutes(config()->integer('session.lifetime'))) => self::Idle,
            default => self::Ended,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Idle => __('Idle'),
            self::SignedOut => __('Signed out'),
            self::Ended => __('Session expired'),
        };
    }

    /** @return 'success'|'warning'|'neutral' */
    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Idle => 'warning',
            self::SignedOut, self::Ended => 'neutral',
        };
    }
}
