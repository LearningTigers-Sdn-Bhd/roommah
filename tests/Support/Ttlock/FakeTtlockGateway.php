<?php

declare(strict_types=1);

namespace Tests\Support\Ttlock;

use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Integrations\Ttlock\TtlockLock;
use App\Integrations\Ttlock\TtlockTokens;
use Carbon\CarbonImmutable;

final class FakeTtlockGateway implements TtlockGateway
{
    public TtlockTokens $tokens;

    public TtlockTokens $refreshedTokens;

    /** @var list<TtlockLock> */
    public array $locks = [];

    /** @var array<int, array<int, array{code: string, label: string}>> */
    public array $passcodes = [];

    /** @var array<string, list<TtlockFailure>> */
    public array $failures = [];

    public ?TtlockFailure $afterIssueFailure = null;

    public ?TtlockFailure $afterRevokeFailure = null;

    /** @var list<string> */
    public array $signInCalls = [];

    /** @var list<string> */
    public array $refreshCalls = [];

    /** @var list<string> */
    public array $lockCalls = [];

    /** @var list<array{lockId: int, code: string, label: string, startsAt: CarbonImmutable, endsAt: CarbonImmutable}> */
    public array $issueCalls = [];

    /** @var list<array{lockId: int, code: string, label: string}> */
    public array $findPasscodeCalls = [];

    /** @var list<array{lockId: int, passcodeId: int}> */
    public array $revokeCalls = [];

    private int $nextPasscodeId = 1;

    public function __construct()
    {
        $this->tokens = new TtlockTokens('fake-access', 'fake-refresh', 7776000);
        $this->refreshedTokens = new TtlockTokens('fake-renewed-access', 'fake-renewed-refresh', 7776000);
    }

    public function signIn(string $username, string $password): TtlockTokens
    {
        $this->signInCalls[] = $username;
        $this->failIfScripted(__FUNCTION__);

        return $this->tokens;
    }

    public function refresh(string $refreshToken): TtlockTokens
    {
        $this->refreshCalls[] = $refreshToken;
        $this->failIfScripted(__FUNCTION__);

        return $this->refreshedTokens;
    }

    /** @return list<TtlockLock> */
    public function locks(string $accessToken): array
    {
        $this->lockCalls[] = $accessToken;
        $this->failIfScripted(__FUNCTION__);

        return $this->locks;
    }

    public function issue(string $accessToken, int $lockId, string $code, string $label, CarbonImmutable $startsAt, CarbonImmutable $endsAt): int
    {
        $this->issueCalls[] = compact('lockId', 'code', 'label', 'startsAt', 'endsAt');
        $this->failIfScripted(__FUNCTION__);

        while (isset($this->passcodes[$lockId][$this->nextPasscodeId])) {
            $this->nextPasscodeId++;
        }
        $id = $this->nextPasscodeId++;
        $this->passcodes[$lockId][$id] = compact('code', 'label');

        if ($this->afterIssueFailure !== null) {
            $failure = $this->afterIssueFailure;
            $this->afterIssueFailure = null;
            throw $failure;
        }

        return $id;
    }

    public function findPasscode(string $accessToken, int $lockId, string $code, string $label): ?int
    {
        $this->findPasscodeCalls[] = compact('lockId', 'code', 'label');
        $this->failIfScripted(__FUNCTION__);

        $matched = null;
        foreach ($this->passcodes[$lockId] ?? [] as $id => $passcode) {
            if ($passcode['code'] === $code && $passcode['label'] === $label) {
                if ($matched !== null) {
                    throw new TtlockFailure('TTLock returned multiple matching PINs. Check this lock in the TTLock app.', false);
                }
                $matched = $id;
            }
        }

        return $matched;
    }

    public function revoke(string $accessToken, int $lockId, int $passcodeId): void
    {
        $this->revokeCalls[] = compact('lockId', 'passcodeId');
        $this->failIfScripted(__FUNCTION__);

        unset($this->passcodes[$lockId][$passcodeId]);

        if ($this->afterRevokeFailure !== null) {
            $failure = $this->afterRevokeFailure;
            $this->afterRevokeFailure = null;
            throw $failure;
        }
    }

    private function failIfScripted(string $operation): void
    {
        if (! empty($this->failures[$operation])) {
            throw array_shift($this->failures[$operation]);
        }
    }
}
