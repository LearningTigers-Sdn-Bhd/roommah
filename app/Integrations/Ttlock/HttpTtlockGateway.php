<?php

declare(strict_types=1);

namespace App\Integrations\Ttlock;

use Carbon\CarbonImmutable;
use Generator;
use SensitiveParameter;

final class HttpTtlockGateway implements TtlockGateway
{
    // TTLock may wait 30 seconds for the gateway to reach the lock over Bluetooth.
    private const int GATEWAY_TIMEOUT = 35;

    private const int LIST_TIMEOUT = 45;

    public function __construct(private readonly TtlockHttpClient $http = new TtlockHttpClient) {}

    public function signIn(#[SensitiveParameter] string $username, #[SensitiveParameter] string $password): TtlockTokens
    {
        return $this->tokens(['username' => $username, 'password' => md5($password)]);
    }

    public function refresh(#[SensitiveParameter] string $refreshToken): TtlockTokens
    {
        return $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    /** @return  list<TtlockLock> */
    public function locks(#[SensitiveParameter] string $accessToken): array
    {
        $locks = [];

        foreach ($this->rows('/v3/lock/list', $accessToken) as $row) {
            $id = $this->id($row, 'lockId');
            $name = (string) $id;

            foreach (['lockAlias', 'lockName'] as $field) {
                $value = $row[$field] ?? null;
                if (is_string($value) && trim($value) !== '') {
                    $name = $value;
                    break;
                }
            }

            $battery = TtlockHttpClient::integer($row['electricQuantity'] ?? null);
            $battery = $battery !== null && $battery >= 0 && $battery <= 100 ? $battery : null;
            $locks[] = new TtlockLock($id, $name, $battery, TtlockHttpClient::integer($row['hasGateway'] ?? null) === 1);
        }

        return $locks;
    }

    public function issue(
        #[SensitiveParameter] string $accessToken,
        int $lockId,
        #[SensitiveParameter] string $code,
        string $label,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
    ): int {
        if (! preg_match('/\A[0-9]{4,9}\z/', $code) || $endsAt <= $startsAt) {
            throw new TtlockFailure('Use a PIN with 4 to 9 digits and an end time after its start.', false);
        }

        $body = $this->http->send('/v3/keyboardPwd/add', [
            'accessToken' => $accessToken,
            'lockId' => $lockId,
            'keyboardPwd' => $code,
            'keyboardPwdName' => $label,
            'keyboardPwdType' => 3,
            'startDate' => $startsAt->getTimestampMs(),
            'endDate' => $endsAt->getTimestampMs(),
            'addType' => 2,
            'date' => now()->getTimestampMs(),
        ], self::GATEWAY_TIMEOUT);

        return $this->id($body, 'keyboardPwdId');
    }

    public function findPasscode(#[SensitiveParameter] string $accessToken, int $lockId, #[SensitiveParameter] string $code, string $label): ?int
    {
        $matched = null;

        foreach ($this->passcodes($accessToken, $lockId) as $id => $row) {
            if (($row['keyboardPwdName'] ?? null) !== $label) {
                continue;
            }

            // TTLock documents PINs as strings; never coerce away leading zeros.
            $remoteCode = $row['keyboardPwd'] ?? null;
            if (! is_string($remoteCode)) {
                throw TtlockFailure::invalidResponse();
            }

            if ($remoteCode === $code) {
                if ($matched !== null) {
                    throw new TtlockFailure('TTLock returned multiple matching PINs. Check this lock in the TTLock app.', false);
                }
                $matched = $id;
            }
        }

        return $matched;
    }

    public function revoke(#[SensitiveParameter] string $accessToken, int $lockId, int $passcodeId): void
    {
        $body = $this->http->send('/v3/keyboardPwd/delete', [
            'accessToken' => $accessToken,
            'lockId' => $lockId,
            'keyboardPwdId' => $passcodeId,
            'deleteType' => 2,
            'date' => now()->getTimestampMs(),
        ], self::GATEWAY_TIMEOUT, allowMissingPasscode: true);

        $result = TtlockHttpClient::integer($body['errcode'] ?? null);
        if ($result === 0) {
            return;
        }
        if ($result !== TtlockHttpClient::NO_PASSCODE_DATA) {
            throw TtlockFailure::invalidResponse();
        }

        // TTLock documents “no password data of this lock”, not “this ID is absent”.
        foreach ($this->passcodes($accessToken, $lockId) as $id => $row) {
            if ($id === $passcodeId) {
                throw new TtlockFailure('TTLock still lists this PIN. Check the lock and try again.', true);
            }
        }
    }

    /** @return  Generator<int, array<string, mixed>> */
    private function passcodes(#[SensitiveParameter] string $accessToken, int $lockId): Generator
    {
        $seen = [];
        foreach ($this->rows('/v3/lock/listKeyboardPwd', $accessToken, $lockId) as $row) {
            $id = $this->id($row, 'keyboardPwdId');
            if (isset($seen[$id]) || (array_key_exists('lockId', $row) && TtlockHttpClient::integer($row['lockId']) !== $lockId)) {
                throw TtlockFailure::invalidResponse();
            }
            $seen[$id] = true;

            yield $id => $row;
        }
    }

    /** @return  Generator<int, array<string, mixed>> */
    private function rows(string $path, #[SensitiveParameter] string $accessToken, ?int $lockId = null): Generator
    {
        $deadline = hrtime(true) / 1e9 + self::LIST_TIMEOUT;
        $scope = $lockId === null ? [] : ['lockId' => $lockId, 'orderBy' => 1];
        $page = 1;
        $expectedPages = null;
        $expectedTotal = null;
        $count = 0;

        do {
            $remaining = $deadline - hrtime(true) / 1e9;
            if ($remaining < 1) {
                throw new TtlockFailure('TTLock did not finish listing records. Try again shortly.', true);
            }

            $body = $this->http->send($path, [
                'accessToken' => $accessToken,
                ...$scope,
                'pageNo' => $page,
                'pageSize' => 100,
                'date' => now()->getTimestampMs(),
            ], min(TtlockHttpClient::CLOUD_TIMEOUT, (int) $remaining), get: $lockId !== null);
            $list = $body['list'] ?? null;
            $pages = TtlockHttpClient::integer($body['pages'] ?? null);
            $total = TtlockHttpClient::integer($body['total'] ?? null);
            $reportedPage = TtlockHttpClient::integer($body['pageNo'] ?? null);
            $expectedPages ??= $pages;
            $expectedTotal ??= $total;

            if (! is_array($list) || ! array_is_list($list) || $pages === null || $pages < 0 || $total === null || $total < 0
                || $reportedPage !== $page || $pages !== $expectedPages || $total !== $expectedTotal
                || ($pages < $page && ! ($pages === 0 && $page === 1 && $list === [])) || ($list === [] && ($page !== 1 || $pages > 1))) {
                throw TtlockFailure::invalidResponse();
            }

            $count += count($list);
            if ($page < $pages ? $count >= $total : $count !== $total) {
                throw TtlockFailure::invalidResponse();
            }

            foreach ($list as $row) {
                if (! is_array($row)) {
                    throw TtlockFailure::invalidResponse();
                }
                yield $row;
            }
        } while (++$page <= $pages);
    }

    /** @param  array<string, string> $credentials */
    private function tokens(#[SensitiveParameter] array $credentials): TtlockTokens
    {
        $secret = config('ttlock.client_secret');
        if (! is_string($secret) || trim($secret) === '') {
            throw new TtlockFailure('Configure the TTLock client secret before connecting.', false);
        }

        $body = $this->http->send('/oauth2/token', ['clientSecret' => $secret, ...$credentials]);
        $access = $body['access_token'] ?? null;
        $refresh = $body['refresh_token'] ?? null;
        $expires = TtlockHttpClient::integer($body['expires_in'] ?? null);

        if (! is_string($access) || trim($access) === '' || ! is_string($refresh) || trim($refresh) === '' || $expires === null || $expires < 1) {
            throw TtlockFailure::invalidResponse();
        }

        return new TtlockTokens($access, $refresh, $expires);
    }

    /** @param  array<string, mixed> $row */
    private function id(#[SensitiveParameter] array $row, string $key): int
    {
        $id = TtlockHttpClient::integer($row[$key] ?? null);
        if ($id === null || $id < 1) {
            throw TtlockFailure::invalidResponse();
        }

        return $id;
    }
}
