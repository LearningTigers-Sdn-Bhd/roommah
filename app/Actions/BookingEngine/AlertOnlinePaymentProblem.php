<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\Staff\PermissionEnum;
use App\Models\Payments\GatewayEvent;
use App\Models\Payments\GatewayPayment;
use App\Models\User;
use App\Notifications\BookingEngine\OnlinePaymentNeedsAttentionNotification;
use App\Notifications\BookingEngine\UnmatchedGatewayPaymentNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\Notification;

/**
 * Tells finance that online money needs a person: a paid order that became no booking, or a paid order that matched none
 * of ours. See SEC-07.
 */
final class AlertOnlinePaymentProblem
{
    public function __construct(private NotificationRecipients $recipients) {}

    public function __invoke(GatewayPayment $payment, string $message): void
    {
        $property = $payment->property()->first();

        if ($property === null) {
            return;
        }

        Notification::send(
            $this->recipients->forPermission($property, PermissionEnum::PaymentRefund),
            new OnlinePaymentNeedsAttentionNotification($property, __('A payment needs attention'), $message),
        );
    }

    /**
     * An order we did not create has no property, so only platform admins are told.
     */
    public function unmatched(GatewayEvent $event, string $orderId, string $amount, string $currency): void
    {
        Notification::send(
            User::query()->where('is_admin', true)->whereNull('deactivated_at')->get(),
            new UnmatchedGatewayPaymentNotification($orderId, $amount, $currency, $event->mode->value),
        );
    }
}
