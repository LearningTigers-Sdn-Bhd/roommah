<?php

declare(strict_types=1);

use App\Integrations\Ttlock\HttpTtlockGateway;
use App\Integrations\Ttlock\TtlockFailure;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'ttlock.base_url' => 'https://ttlock.example',
        'ttlock.client_id' => 'test-client',
        'ttlock.client_secret' => 'test-secret',
    ]);
    Http::preventStrayRequests();
});

it('exchanges the lowercase password digest and renews with only the refresh grant', function (): void {
    Http::fakeSequence('https://ttlock.example/oauth2/token')
        ->push(['access_token' => 'initial', 'refresh_token' => 'initial-refresh', 'expires_in' => 3600])
        ->push(['access_token' => 'renewed', 'refresh_token' => 'renewed-refresh', 'expires_in' => '7200']);

    $gateway = new HttpTtlockGateway;
    $tokens = $gateway->signIn('user@example.test', '123456');
    $renewed = $gateway->refresh($tokens->refreshToken);

    expect([$tokens->accessToken, $tokens->expiresIn, $renewed->accessToken, $renewed->refreshToken, $renewed->expiresIn])
        ->toBe(['initial', 3600, 'renewed', 'renewed-refresh', 7200]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
        && $request->data() === [
            'clientId' => 'test-client',
            'clientSecret' => 'test-secret',
            'username' => 'user@example.test',
            'password' => 'e10adc3949ba59abbe56e057f20f883e',
        ]);
    Http::assertSent(fn (Request $request): bool => $request->data() === [
        'clientId' => 'test-client',
        'clientSecret' => 'test-secret',
        'grant_type' => 'refresh_token',
        'refresh_token' => 'initial-refresh',
    ]);
});

it('reads every lock page and maps battery, alias and gateway fields', function (): void {
    Http::fake(['https://ttlock.example/v3/lock/list' => function (Request $request) {
        $rows = [
            1 => [['lockId' => 42, 'lockAlias' => 'Lobby', 'lockName' => 'Model A', 'electricQuantity' => '65', 'hasGateway' => 1]],
            2 => [['lockId' => '43', 'lockAlias' => '', 'lockName' => 'Model B', 'electricQuantity' => -1, 'hasGateway' => '0']],
        ];
        $page = (int) $request['pageNo'];
        expect($request['accessToken'])->toBe('test-access');
        expect($request['date'])->toBe(1791979200000);

        return Http::response(['list' => $rows[$page], 'pageNo' => $page, 'pages' => 2, 'total' => 2]);
    }]);

    $locks = (new HttpTtlockGateway)->locks('test-access');

    expect(array_map(fn ($lock): array => [$lock->id, $lock->name, $lock->batteryPercent, $lock->hasGateway], $locks))
        ->toBe([[42, 'Lobby', 65, true], [43, 'Model B', null, false]]);
});

it('writes a custom timed PIN through the gateway without dropping its leading zero', function (): void {
    Http::fake(['https://ttlock.example/v3/keyboardPwd/add' => Http::response(['keyboardPwdId' => '81'])]);
    $start = CarbonImmutable::parse('2026-05-04 15:30:00', 'Asia/Kuala_Lumpur');

    $id = (new HttpTtlockGateway)->issue('test-access', 7, '042689', 'r-471', $start, $start->addHour());

    expect($id)->toBe(81);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->data() === [
        'clientId' => 'test-client',
        'accessToken' => 'test-access',
        'lockId' => 7,
        'keyboardPwd' => '042689',
        'keyboardPwdName' => 'r-471',
        'keyboardPwdType' => 3,
        'startDate' => 1777879800000,
        'endDate' => 1777883400000,
        'addType' => 2,
        'date' => 1791979200000,
    ]);
});

it('reconciles by both exact PIN and exact label across pages', function (): void {
    Http::fake(['https://ttlock.example/v3/lock/listKeyboardPwd?*' => function (Request $request) {
        expect($request->method())->toBe('GET');
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        expect($query)->toMatchArray(['clientId' => 'test-client', 'accessToken' => 'test-access', 'lockId' => '7', 'orderBy' => '1']);
        $rows = [
            1 => [
                ['keyboardPwdId' => 31, 'keyboardPwd' => '042689', 'keyboardPwdName' => 'other', 'lockId' => 7],
                ['keyboardPwdId' => 32, 'keyboardPwd' => '42689', 'keyboardPwdName' => 'r-471', 'lockId' => 7],
            ],
            2 => [['keyboardPwdId' => 33, 'keyboardPwd' => '042689', 'keyboardPwdName' => 'r-471', 'lockId' => 7]],
        ];
        $page = (int) $query['pageNo'];

        return Http::response(['list' => $rows[$page], 'pageNo' => $page, 'pages' => 2, 'total' => 3]);
    }]);

    expect((new HttpTtlockGateway)->findPasscode('test-access', 7, '042689', 'r-471'))->toBe(33);
});

it('refuses to pick a PIN when distinct remote credentials both match', function (): void {
    $match = ['keyboardPwd' => '042689', 'keyboardPwdName' => 'r-471'];
    Http::fake(['https://ttlock.example/v3/lock/listKeyboardPwd?*' => Http::response([
        'list' => [
            ['keyboardPwdId' => 31, ...$match],
            ['keyboardPwdId' => 32, ...$match],
        ],
        'pageNo' => 1,
        'pages' => 1,
        'total' => 2,
    ])]);

    expect(fn () => (new HttpTtlockGateway)->findPasscode('test-access', 7, '042689', 'r-471'))
        ->toThrow(TtlockFailure::class, 'TTLock returned multiple matching PINs.');
});

it('deletes once through the lock gateway', function (): void {
    Http::fake(['https://ttlock.example/v3/keyboardPwd/delete' => Http::response(['errcode' => 0])]);

    (new HttpTtlockGateway)->revoke('test-access', 7, 81);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->data() === [
        'clientId' => 'test-client',
        'accessToken' => 'test-access',
        'lockId' => 7,
        'keyboardPwdId' => 81,
        'deleteType' => 2,
        'date' => 1791979200000,
    ]);
    Http::assertSentCount(1);
});

it('treats a reported deletion miss as complete only after all pages confirm it', function (): void {
    Http::fake(['https://ttlock.example/v3/keyboardPwd/delete' => Http::response(['errcode' => -1007])]);
    Http::fakeSequence('https://ttlock.example/v3/lock/listKeyboardPwd?*')
        ->push(['list' => [['keyboardPwdId' => 55]], 'pageNo' => 1, 'pages' => 2, 'total' => 2])
        ->push(['list' => [['keyboardPwdId' => 56]], 'pageNo' => 2, 'pages' => 2, 'total' => 2]);

    (new HttpTtlockGateway)->revoke('test-access', 7, 81);

    Http::assertSentCount(3);
});

it('does not assume a PIN is absent after a deletion miss', function (array $secondPage): void {
    Http::fake(['https://ttlock.example/v3/keyboardPwd/delete' => Http::response(['errcode' => -1007])]);
    Http::fakeSequence('https://ttlock.example/v3/lock/listKeyboardPwd?*')
        ->push(['list' => [['keyboardPwdId' => 55]], 'pageNo' => 1, 'pages' => 2, 'total' => 2])
        ->push($secondPage);

    expect(fn () => (new HttpTtlockGateway)->revoke('test-access', 7, 81))->toThrow(TtlockFailure::class);
    Http::assertSentCount(3);
})->with([
    'target PIN on another page' => [['list' => [['keyboardPwdId' => 81]], 'pageNo' => 2, 'pages' => 2, 'total' => 2]],
    'provider returned incomplete pagination' => [['list' => [], 'pageNo' => 2]],
    'provider omitted a record' => [['list' => [], 'pageNo' => 2, 'pages' => 2, 'total' => 2]],
    'provider repeated a record' => [['list' => [['keyboardPwdId' => 55]], 'pageNo' => 2, 'pages' => 2, 'total' => 2]],
]);

it('does not forward credential-bearing requests to redirects', function (): void {
    Http::fake(['https://ttlock.example/oauth2/token' => Http::response('', 307, ['Location' => 'https://untrusted.example/collect'])]);

    expect(fn () => (new HttpTtlockGateway)->signIn('user@example.test', 'example-password'))
        ->toThrow(TtlockFailure::class, 'TTLock redirected the request.');
    Http::assertSentCount(1);
});

it('refuses to send credentials to an unsafe endpoint', function (string $endpoint): void {
    config(['ttlock.base_url' => $endpoint]);

    expect(fn () => (new HttpTtlockGateway)->signIn('user@example.test', 'example-password'))
        ->toThrow(TtlockFailure::class, 'Configure an HTTPS TTLock API URL');
    Http::assertNothingSent();
})->with([
    'unencrypted' => ['http://ttlock.example'],
    'malformed' => ['https://invalid host'],
    'includes user info' => ['https://user:pass@ttlock.example'],
]);

it('does not resend a timed-out PIN write or surface raw exception details', function (): void {
    $attempts = 0;
    Http::fake(['https://ttlock.example/v3/keyboardPwd/add' => function (Request $request) use (&$attempts) {
        $attempts++;

        return Http::failedConnection('transport-secret test-access 042689')($request);
    }]);
    $start = CarbonImmutable::parse('2026-05-04T07:30:00Z');

    expect(fn () => (new HttpTtlockGateway)->issue('test-access', 7, '042689', 'r-471', $start, $start->addHour()))
        ->toThrow(function (TtlockFailure $failure): void {
            expect($failure->retryable)->toBeTrue();
            expect($failure->getMessage())->toBe('TTLock did not respond. Check the connection and try again.');
            expect($failure->getPrevious())->toBeNull();
        });
    expect($attempts)->toBe(1);
});

it('classifies provider refusals without passing through the response body', function (int $status, array $body, bool $retryable, bool $duplicate = false): void {
    Http::fake(['https://ttlock.example/v3/lock/list' => Http::response([...$body, 'errmsg' => 'provider-token-and-pin'], $status)]);

    expect(fn () => (new HttpTtlockGateway)->locks('test-access'))->toThrow(function (TtlockFailure $failure) use ($retryable, $duplicate): void {
        expect($failure->retryable)->toBe($retryable);
        expect($failure->duplicate)->toBe($duplicate);
        expect($failure->getMessage())->not->toContain('provider-token-and-pin');
        expect($failure->getPrevious())->toBeNull();
    });
})->with([
    'gateway busy' => [200, ['errcode' => '-3003'], true],
    'expired credentials' => [200, ['errcode' => 10004], false],
    'lock memory full' => [200, ['errcode' => -3009], false],
    'duplicate PIN' => [200, ['errcode' => -3007], false, true],
    'unauthorized' => [403, [], false],
    'throttled' => [429, [], true],
    'provider outage' => [503, [], true],
    'missing response data' => [200, [], true],
]);
