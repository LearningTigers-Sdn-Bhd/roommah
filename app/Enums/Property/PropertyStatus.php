<?php

declare(strict_types=1);

namespace App\Enums\Property;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PropertyStatus: string
{
    case Onboarding = 'onboarding';
    case PendingApproval = 'pending_approval';
    case Live = 'live';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Onboarding => __('Onboarding'),
            self::PendingApproval => __('Pending approval'),
            self::Live => __('Live'),
            self::Suspended => __('Suspended'),
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Onboarding => in_array($target, [self::PendingApproval, self::Live, self::Suspended], true),
            self::PendingApproval => in_array($target, [self::Onboarding, self::Live, self::Suspended], true),
            self::Live => $target === self::Suspended,
            self::Suspended => in_array($target, [self::Onboarding, self::PendingApproval, self::Live], true),
        };
    }
}
