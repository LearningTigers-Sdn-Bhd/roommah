<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use App\Enums\Accounts\SignInSessionStatus;
use App\Models\Accounts\SignInEvent;
use App\Models\Staff\PropertyMembership;
use App\Services\Accounts\NetworkNames;
use App\Services\Onboarding\SignInLogDirectory;
use Spatie\LaravelData\Data;

/**
 * One sign-in row for platform admins. An attempt on an email with no account has no user. Needs the
 * {@see SignInLogDirectory::RELATIONS} loaded.
 */
final class AdminSignInEventData extends Data
{
    public function __construct(
        public int $id,
        public string $occurredAt,
        public ?string $userName,
        public ?string $userEmail,
        public ?string $userWhere,
        public string $result,
        public string $resultLabel,
        public string $ipAddress,
        public ?string $city,
        public ?string $region,
        public ?string $countryCode,
        public ?string $network,
        public ?string $os,
        public ?string $browser,
        public ?string $session,
        public ?string $sessionTone,
        public ?string $lastActiveAt,
    ) {}

    public static function fromModel(SignInEvent $event, NetworkNames $networks): self
    {
        $user = $event->user;
        $status = SignInSessionStatus::at($event->last_active_at, $event->signed_out_at, now());

        return new self(
            id: $event->id,
            occurredAt: $event->occurred_at->toIso8601String(),
            userName: $user?->name,
            userEmail: $user?->email,
            userWhere: match (true) {
                $user === null => null,
                $user->is_admin => (string) __('Platform admin'),
                $user->partner !== null => $user->partner->name,
                default => implode(', ', $user->memberships
                    ->filter(static fn (PropertyMembership $membership): bool => $membership->deactivated_at === null)
                    ->map(static fn (PropertyMembership $membership): string => $membership->property->name)
                    ->unique()
                    ->all()) ?: null,
            },
            result: $event->result->value,
            resultLabel: $event->result->label(),
            ipAddress: $event->ip_address,
            city: $event->city,
            region: $event->region,
            countryCode: $event->country_code,
            network: $networks->name($event->asn),
            os: $event->os,
            browser: $event->browser,
            session: $status?->label(),
            sessionTone: $status?->tone(),
            lastActiveAt: $event->last_active_at?->toIso8601String(),
        );
    }
}
