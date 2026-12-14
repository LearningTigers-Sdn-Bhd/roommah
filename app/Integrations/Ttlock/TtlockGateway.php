<?php

declare(strict_types=1);

namespace App\Integrations\Ttlock;

use Carbon\CarbonImmutable;

interface TtlockGateway
{
    public function signIn(string $username, string $password): TtlockTokens;

    public function refresh(string $refreshToken): TtlockTokens;

    /** @return  list<TtlockLock> */
    public function locks(string $accessToken): array;

    public function issue(string $accessToken, int $lockId, string $code, string $label, CarbonImmutable $startsAt, CarbonImmutable $endsAt): int;

    public function findPasscode(string $accessToken, int $lockId, string $code, string $label): ?int;

    public function revoke(string $accessToken, int $lockId, int $passcodeId): void;
}
