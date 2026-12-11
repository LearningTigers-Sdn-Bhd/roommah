<?php

declare(strict_types=1);

namespace App\Actions\Accounts;

use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
use App\Models\User;
use App\Services\Accounts\DeviceDescriber;
use App\Services\Accounts\VisitorLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;

final class RecordSignIn
{
    public const string SUPPORT_SWITCH_CONTEXT_KEY = 'sign_in_log.support_switch';

    public function __construct(
        private readonly DeviceDescriber $devices,
        private readonly VisitorLocation $location,
    ) {}

    public function __invoke(SignInResult $result, ?User $user, Request $request): bool
    {
        if (Context::hasHidden(self::SUPPORT_SWITCH_CONTEXT_KEY)) {
            return false;
        }

        $ipAddress = $request->ip() ?? 'unknown';

        $event = SignInEvent::query()->create([
            'user_id' => $user?->id,
            'result' => $result,
            'ip_address' => $ipAddress,
            'ip_address_hash' => SignInEvent::hashIp($ipAddress),
            'country_code' => $this->location->countryCode($request),
            'city' => $this->location->place($request, 'cf-ipcity'),
            'region' => $this->location->place($request, 'cf-region'),
            'asn' => $this->asn($request),
            ...$this->devices->describe($request->userAgent()),
            'occurred_at' => now(),
            'last_active_at' => $result === SignInResult::Succeeded ? now() : null,
        ]);

        if ($result === SignInResult::Succeeded && $request->hasSession()) {
            $request->session()->put([
                SignInEvent::SESSION_KEY => $event->id,
                TouchSignInSession::TOUCHED_AT_KEY => now()->getTimestamp(),
            ]);
        }

        return true;
    }

    private function asn(Request $request): ?int
    {
        $asn = (string) $request->header('X-Client-ASN');

        return preg_match('/^[1-9]\d{0,9}$/', $asn) === 1 && (int) $asn <= 4294967295 ? (int) $asn : null;
    }
}
