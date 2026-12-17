<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Channels\OtaChannel;
use App\Models\Channels\PropertyOtaAccount;
use App\Models\Property\Property;

final class OtaAccounts
{
    /** @return array<string,mixed> */
    public function for(Property $property): array
    {
        return [
            'choices' => OtaChannel::query()->where('is_active', true)->orderBy('is_other')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'is_other']),
            'accounts' => PropertyOtaAccount::query()->where('property_id', $property->id)->with('channel')->orderByRaw('processed_at IS NOT NULL')->latest('id')->get()
                ->map(static fn (PropertyOtaAccount $row): array => [
                    'id' => $row->id, 'channelId' => $row->ota_channel_id, 'name' => $row->custom_name ?? $row->channel->name,
                    'listing' => $row->listing_id, 'hasLogin' => $row->getRawOriginal('username') !== null,
                    'processed' => $row->processed_at?->toDateString(), 'revision' => $row->revision,
                ]),
        ];
    }
}
