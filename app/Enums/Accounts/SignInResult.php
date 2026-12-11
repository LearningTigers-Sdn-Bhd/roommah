<?php

declare(strict_types=1);

namespace App\Enums\Accounts;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum SignInResult: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case TwoFactorFailed = 'two_factor_failed';
    case LockedOut = 'locked_out';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => __('Signed in'),
            self::Failed => __('Wrong email or password'),
            self::TwoFactorFailed => __('Wrong two-factor code'),
            self::LockedOut => __('Locked out'),
        };
    }
}
