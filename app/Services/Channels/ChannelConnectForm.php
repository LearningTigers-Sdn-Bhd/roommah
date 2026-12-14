<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\ChannelConnectFieldData;
use App\Models\Channels\ChannelConnection;

/**
 * Turns an adapter descriptor into the inputs of the Connect form, in the adapter's order. Hidden params are Channex's
 * own and never shown. It writes nothing.
 */
final class ChannelConnectForm
{
    /**
     * @param  array<string, mixed>  $adapter
     * @return list<ChannelConnectFieldData>
     */
    public function fields(array $adapter): array
    {
        $params = array_filter(
            $adapter['params'] ?? [],
            static fn (array $param, string|int $name): bool => ! in_array($param['type'] ?? null, ['hidden', 'password'], true)
                && ! str_contains(strtolower((string) $name), 'password')
                && ! str_contains(strtolower((string) $name), 'secret'),
            ARRAY_FILTER_USE_BOTH,
        );
        uasort($params, static fn (array $a, array $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));
        $fields = [];

        foreach ($params as $name => $param) {
            $rule = array_find(
                $param['rules'] ?? [],
                static fn (array $rule): bool => ($rule['apply'] ?? null) === 'hidden',
            );
            $default = $param['default'] ?? null;

            $fields[] = new ChannelConnectFieldData(
                name: (string) $name,
                type: in_array($param['type'] ?? 'string', ['boolean', 'select', 'integer'], true) ? $param['type'] : 'string',
                label: (string) ($param['title'] ?? $name),
                hint: isset($param['description']) ? (string) $param['description'] : null,
                placeholder: null,
                options: array_values($param['options'] ?? []),
                default: is_bool($default) || is_int($default) || is_string($default) ? $default : null,
                required: in_array($name, ChannelConnection::HOTEL_ID_KEYS, true),
                hiddenWhenField: $rule['influence_field'] ?? null,
                hiddenWhenValue: $rule === null ? null : ($rule['when'] ?? null),
            );
        }

        return $fields;
    }
}
