<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\MailActorType;
use App\Enums\Notifications\MailStatus;
use App\Models\Notifications\MailEvent;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AdminMailEventData extends Data
{
    public function __construct(
        public int $id,
        public ?int $propertyId,
        public ?string $propertyCode,
        public ?string $propertyName,
        public MailActorType $actorType,
        public string $actorTypeLabel,
        public ?int $actorUserId,
        public ?string $actorName,
        public ?string $notificationType,
        public string $recipient,
        public int $recipientCount,
        public string $subject,
        public MailStatus $status,
        public string $statusLabel,
        public ?string $providerMessageId,
        public ?string $error,
        public string $sentAt,
    ) {}

    public static function fromMailEvent(MailEvent $event): self
    {
        return new self(
            id: $event->id,
            propertyId: $event->property_id,
            propertyCode: $event->property?->code,
            propertyName: $event->property?->name,
            actorType: $event->actor_type,
            actorTypeLabel: $event->actor_type->label(),
            actorUserId: $event->actor_user_id,
            actorName: $event->actor?->name,
            notificationType: $event->notification_type,
            recipient: $event->recipient,
            recipientCount: $event->recipient_count,
            subject: $event->subject,
            status: $event->status,
            statusLabel: $event->status->label(),
            providerMessageId: $event->provider_message_id,
            error: $event->error,
            sentAt: $event->sent_at->toIso8601String(),
        );
    }
}
