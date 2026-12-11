<?php

declare(strict_types=1);

namespace App\Data\Staff;

use App\Models\Staff\StaffInvitation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StaffInvitationData extends Data
{
    public function __construct(
        public int $id,
        public string $email,
        public int $role_id,
        public string $role_name,
        public string $expires_at,
        public bool $is_expired,
        public string $last_sent_at,
    ) {}

    public static function fromInvitation(StaffInvitation $invitation): self
    {
        return new self(
            id: $invitation->id,
            email: $invitation->email,
            role_id: $invitation->role_id,
            role_name: $invitation->role->name,
            expires_at: $invitation->expires_at->toIso8601String(),
            is_expired: $invitation->expires_at->isPast(),
            last_sent_at: $invitation->last_sent_at->toIso8601String(),
        );
    }
}
