<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\GuestEmailKey;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Reservations\PropertyGuestEmail;

/**
 * Resolves, validates, and renders property-scoped guest email templates and placeholders.
 */
final class GuestEmailTemplates
{
    /**
     * @return array{email: string, label: string, subject: string, body: string, is_custom: bool, placeholders: list<string>}
     */
    public function resolve(Property $property, GuestEmailKey $key): array
    {
        $row = PropertyGuestEmail::query()
            ->where('property_id', $property->id)
            ->where('email', $key->value)
            ->first();

        return [
            'email' => $key->value,
            'label' => $key->label(),
            'subject' => $row !== null ? $row->subject : $key->defaultSubject(),
            'body' => $row !== null ? $row->body : $key->defaultBody(),
            'is_custom' => $row !== null,
            'placeholders' => $key->placeholders(),
        ];
    }

    /**
     * @return list<array{email: string, label: string, subject: string, body: string, is_custom: bool, placeholders: list<string>}>
     */
    public function allForProperty(Property $property): array
    {
        $rows = PropertyGuestEmail::query()
            ->where('property_id', $property->id)
            ->get()
            ->keyBy(static fn (PropertyGuestEmail $row): string => $row->email->value);

        return array_map(static function (GuestEmailKey $key) use ($rows): array {
            $row = $rows->get($key->value);

            return [
                'email' => $key->value,
                'label' => $key->label(),
                'subject' => $row !== null ? $row->subject : $key->defaultSubject(),
                'body' => $row !== null ? $row->body : $key->defaultBody(),
                'is_custom' => $row !== null,
                'placeholders' => $key->placeholders(),
            ];
        }, GuestEmailKey::cases());
    }

    public function validatePlaceholders(GuestEmailKey $key, string $subject, string $body): void
    {
        $allowed = $key->placeholders();
        preg_match_all('/\{([a-z0-9_]+)\}/i', $subject.' '.$body, $matches);

        foreach (array_unique($matches[1]) as $found) {
            if (! in_array($found, $allowed, true)) {
                throw ActionRefused::because(
                    sprintf('Unknown placeholder: {%s}. Use only the supported placeholders.', $found),
                    'unknown_placeholder',
                );
            }
        }
    }

    /**
     * @param  array<string, string>  $values
     * @return array{subject: string, body: string}
     */
    public function render(Property $property, GuestEmailKey $key, array $values): array
    {
        $template = $this->resolve($property, $key);
        $replacements = [];

        foreach ($key->placeholders() as $placeholder) {
            $replacements['{'.$placeholder.'}'] = $values[$placeholder] ?? '';
        }

        return [
            'subject' => strtr($template['subject'], $replacements),
            'body' => strtr($template['body'], $replacements),
        ];
    }
}
