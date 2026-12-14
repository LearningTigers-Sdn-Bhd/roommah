<?php

declare(strict_types=1);

namespace App\Enums\DoorLocks;

enum PasscodeStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Failed = 'failed';
    case Revoking = 'revoking';
    case RevocationFailed = 'revocation_failed';
    case Revoked = 'revoked';
    case Expired = 'expired';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending, self::Failed => [self::Active, self::Failed, self::Revoking, self::Expired],
            self::Active => [self::Revoking, self::Expired],
            self::Revoking, self::RevocationFailed => [self::Revoking, self::RevocationFailed, self::Revoked, self::Expired],
            self::Revoked, self::Expired => [],
        }, true);
    }

    /** @return list<self> */
    public static function unresolved(): array
    {
        return [self::Pending, self::Active, self::Failed, self::Revoking, self::RevocationFailed];
    }
}
