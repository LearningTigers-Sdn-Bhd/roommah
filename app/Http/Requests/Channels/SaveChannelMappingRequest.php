<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Models\Channels\ChannelConnection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The mapping lines of one connection. Each chosen line must be a pair of this connection's channel property; the OTA
 * room and rate are checked again against the OTA's own list by the action.
 */
final class SaveChannelMappingRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ChannelConnection|null $connection */
        $connection = $this->route('connection');
        $channelPropertyId = $connection?->channel_property_id;

        return [
            'lines' => ['present', 'array', 'max:500'],
            'lines.*.rate_plan_mapping_id' => [
                'required',
                'integer',
                Rule::exists('channel_rate_plan_mappings', 'id')->where('channel_property_id', $channelPropertyId),
            ],
            'lines.*.occupancy' => ['required', 'integer', 'min:1', 'max:50'],
            'lines.*.ota' => ['nullable', 'string', 'max:100'],
            'lines.*.is_primary' => ['nullable', 'boolean'],
            'lines.*.rate_type' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return list<array{rate_plan_mapping_id: int, occupancy: int, ota: string|null, is_primary?: bool, rate_type?: string|null}>
     */
    public function lines(): array
    {
        /** @var list<array{rate_plan_mapping_id: int, occupancy: int, ota: string|null, is_primary?: bool, rate_type?: string|null}> $lines */
        $lines = $this->validated()['lines'];

        return $lines;
    }
}
