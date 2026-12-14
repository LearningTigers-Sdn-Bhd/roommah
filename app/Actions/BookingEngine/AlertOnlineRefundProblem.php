<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\Staff\PermissionEnum;
use App\Models\Payments\GatewayRefund;
use App\Notifications\BookingEngine\OnlineRefundNeedsAttentionNotification;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\Notification;

/**
 * Tells finance that a Curlec refund failed or could not be sent. The credit stays on the folio.
 */
final class AlertOnlineRefundProblem
{
    public function __construct(private NotificationRecipients $recipients) {}

    public function __invoke(GatewayRefund $refund, string $message): void
    {
        $property = $refund->property()->first();

        if ($property === null) {
            return;
        }

        Notification::send(
            $this->recipients->forPermission($property, PermissionEnum::PaymentRefund),
            new OnlineRefundNeedsAttentionNotification($property, __('A refund needs attention'), $message),
        );
    }
}
