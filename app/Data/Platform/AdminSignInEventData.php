<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Models\Accounts\SignInEvent;
use Spatie\LaravelData\Data;

/**
 * One sign-in row for platform admins. An attempt on an email with no account has no user.
 */
final class AdminSignInEventData extends Data
{
    public function __construct(
        public int $id,
        public string $occurredAt,
        public ?string $userName,
        public ?string $userEmail,
        public bool $isAdmin,
        public string $result,
        public string $resultLabel,
        public string $ipAddress,
        public ?string $location,
        public ?string $device,
    ) {}

    public static function fromModel(SignInEvent $event): self
    {
        return new self(
            id: $event->id,
            occurredAt: $event->occurred_at->toIso8601String(),
            userName: $event->user?->name,
            userEmail: $event->user?->email,
            isAdmin: (bool) $event->user?->is_admin,
            result: $event->result->value,
            resultLabel: $event->result->label(),
            ipAddress: $event->ip_address,
            location: self::join([$event->city, $event->region, $event->country_code]),
            device: self::join([$event->browser, $event->os]),
        );
    }

    /**
     * @param  list<string|null>  $parts
     */
    private static function join(array $parts): ?string
    {
        $text = implode(', ', array_filter($parts, static fn (?string $part): bool => filled($part)));

        return $text === '' ? null : $text;
    }
}
