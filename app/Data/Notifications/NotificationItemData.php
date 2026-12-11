<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Notifications\PropertyDatabaseNotification;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class NotificationItemData extends Data
{
    public function __construct(
        public string $id,
        public string $type,
        public string $typeLabel,
        public string $icon,
        public string $tone,
        public string $title,
        public string $body,
        public ?string $url,
        public ?string $propertyCode,
        public ?string $propertyName,
        public bool $read,
        public ?string $readAt,
        public string $createdAt,
    ) {}

    public static function fromNotification(PropertyDatabaseNotification $notification): self
    {
        $enum = NotificationType::tryFrom($notification->type);
        $data = $notification->data;
        $title = isset($data['title']) && is_string($data['title']) ? $data['title'] : '';
        $body = isset($data['body']) && is_string($data['body']) ? $data['body'] : '';
        $url = isset($data['url']) && is_string($data['url']) && $data['url'] !== '' ? $data['url'] : null;

        return new self(
            id: $notification->id,
            type: $notification->type,
            typeLabel: $enum !== null ? $enum->label() : $notification->type,
            icon: $enum !== null ? $enum->icon() : 'bell',
            tone: $enum !== null ? $enum->tone() : 'neutral',
            title: $title,
            body: $body,
            url: $url,
            propertyCode: $notification->property?->code,
            propertyName: $notification->property?->name,
            read: $notification->read_at !== null,
            readAt: $notification->read_at?->toIso8601String(),
            createdAt: $notification->created_at?->toIso8601String() ?? '',
        );
    }
}
