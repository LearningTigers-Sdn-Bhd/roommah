<?php

declare(strict_types=1);

namespace App\Enums\GuestRequests;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum GuestRequestSource: string
{
    case InPerson = 'in_person';
    case Phone = 'phone';
    case Message = 'message';
    case Concierge = 'concierge';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => __('In person'),
            self::Phone => __('Phone'),
            self::Message => __('Message'),
            self::Concierge => __('Concierge'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function staffOptions(): array
    {
        return array_map(
            static fn (self $source): array => ['value' => $source->value, 'label' => $source->label()],
            [self::InPerson, self::Phone, self::Message],
        );
    }
}
