<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PartnerData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public PartnerStatus $status,
        public ?string $email,
        public int $propertyCount,
        public ?string $invitationExpiresAt,
    ) {}

    public static function fromPartner(Partner $partner): self
    {
        return new self($partner->id, $partner->name, $partner->status, $partner->user->email ?? $partner->invitation?->email,
            $partner->properties_count ?? 0, $partner->status === PartnerStatus::Invited ? $partner->invitation?->expires_at->toIso8601String() : null);
    }
}
