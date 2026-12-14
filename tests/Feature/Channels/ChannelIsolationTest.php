<?php

declare(strict_types=1);

use App\Actions\Channels\RecordChannelAlert;
use App\Actions\Channels\StoreChannelRevision;
use App\Enums\Channels\ChannelAlertEvent;
use App\Integrations\Channex\ChannexChannelMapper;
use App\Services\Channels\ChannelConnectForm;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Channels\ChannelRevisionRefused;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

test('a revision can never switch channel property or booking on replay', function (): void {
    $first = ChannelTestHelper::synced(PropertyTestHelper::createProperty());
    $second = ChannelTestHelper::synced(PropertyTestHelper::createProperty());
    $store = app(StoreChannelRevision::class);
    $data = ['id' => 'rev-1', 'booking_id' => 'stay-1', 'status' => 'new'];
    $saved = $store($first, $data);

    expect($store($first, $data)->id)->toBe($saved->id)
        ->and($store($second, $data))->toBeNull()
        ->and($store($first, [...$data, 'booking_id' => 'stay-2']))->toBeNull()
        ->and($store($second, [...$data, 'id' => 'rev-2', 'property_id' => $first->external_property_id]))->toBeNull()
        ->and($second->bookingRevisions()->count())->toBe(0);
});

test('a mapped plan cannot silently book a different room type', function (): void {
    [$property, $room, $plan] = ChannelTestHelper::sellableProperty();
    $channel = ChannelTestHelper::synced($property);
    $pair = ChannelTestHelper::mapPair($channel, $room, $plan);
    $data = ['rooms' => [[
        'room_type_id' => 'another-room',
        'rate_plan_id' => $pair->external_rate_plan_id,
        'checkin_date' => '2026-11-10',
        'checkout_date' => '2026-11-12',
        'amount' => '200.00',
        'occupancy' => ['adults' => 1],
    ]]];

    expect(fn () => app(ChannelRevisionMapper::class)->units($channel, $data, 'OTA'))->toThrow(ChannelRevisionRefused::class);
});

test('revisions and alerts retain virtual card instructions without retaining credentials', function (): void {
    $channel = ChannelTestHelper::synced(PropertyTestHelper::createProperty());
    $data = [
        'id' => 'rev-3', 'booking_id' => 'stay-3', 'status' => 'new',
        'guarantee' => ['is_virtual' => true, 'card_number' => 'private-value', 'cvv' => 'private-value',
            'meta' => ['virtual_card_effective_date' => '2026-11-11', 'number' => 'private-value']],
        'nested' => ['password' => 'private-value', 'card' => ['number' => 'private-value']],
    ];
    $revision = app(StoreChannelRevision::class)($channel, $data);
    $alert = app(RecordChannelAlert::class)($channel, ChannelAlertEvent::BookingNotSaved, $data);

    foreach ([$revision, $alert] as $record) {
        expect($record->getRawOriginal('payload'))->not->toContain('private-value')
            ->and($record->payload['guarantee']['is_virtual'])->toBeTrue()
            ->and($record->payload['guarantee']['meta']['virtual_card_effective_date'])->toBe('2026-11-11');
    }
});

test('only non-credential adapter fields reach the form and saved settings', function (): void {
    $fields = ['hotel_id', 'username', 'api_key', 'access_token', 'login_password', 'client_secret'];
    $adapter = ['params' => array_fill_keys($fields, ['type' => 'string'])];
    $input = array_fill_keys($fields, 'value');

    expect(app(ChannexChannelMapper::class)->settings($adapter, $input))->toBe(['hotel_id' => 'value'])
        ->and(array_column(app(ChannelConnectForm::class)->fields($adapter), 'name'))->toBe(['hotel_id']);
});
