<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Models\Property\Property;
use App\Notifications\Onboarding\SupportMoneyCorrected;
use App\Services\Notifications\NotificationRecipients;

final class NotifySupportMoneyCorrection
{
    public function __construct(private readonly NotificationRecipients $recipients) {}

    public function __invoke(Property $property, string $route, string $by): void
    {
        foreach ($this->recipients->owners($property) as $owner) {
            $owner->notify(new SupportMoneyCorrected($property, $route, $by));
        }
    }
}
