<?php

declare(strict_types=1);

use App\Actions\Channels\IngestChannelBooking;
use App\Actions\Channels\StoreChannelRevision;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Channels\ChannelAlertEvent;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\OtaChannel;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Rooms\Room;
use Illuminate\Support\Facades\Http;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'test-key',
        'services.channex.group_id' => 'test-group',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

test('ota collected payment posts once per folio on new booking, handles modifications delta, and records alert on failure', function () {
    OtaChannel::factory()->create(['code' => 'booking_com', 'name' => 'Booking.com', 'channex_code' => 'BookingCom']);
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'is_other' => true]);

    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    Room::factory()->for($property)->for($roomType)->create(['number' => '102']);
    PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    BusinessDate::factory()->for($property)->create(['date' => now()->toDateString(), 'status' => BusinessDateStatus::Open]);

    $channelProperty = ChannelTestHelper::synced($property);
    $pair = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    Http::fake(['https://channex.test/api/v1/booking_revisions/*/ack' => Http::response(['meta' => ['message' => 'ok']])]);

    $store = app(StoreChannelRevision::class);
    $ingest = app(IngestChannelBooking::class);

    // Property-collect booking does not post an OTA payment.
    $propCollect = $store($channelProperty, [
        'id' => 'rev-prop',
        'booking_id' => 'bk-prop',
        'status' => 'new',
        'ota_name' => 'Booking.com',
        'currency' => 'MYR',
        'amount' => '200.00',
        'payment_collect' => 'property',
        'customer' => ['name' => 'Prop', 'surname' => 'Pay'],
        'rooms' => [[
            'room_type_id' => 'rt-'.$roomType->id,
            'rate_plan_id' => $pair->external_rate_plan_id,
            'checkin_date' => now()->addDay()->toDateString(),
            'checkout_date' => now()->addDays(2)->toDateString(),
            'occupancy' => ['adults' => 1],
            'amount' => '200.00',
        ]],
    ]);
    expect($ingest($propCollect)->ok)->toBeTrue()
        ->and(Payment::query()->where('property_id', $property->id)->count())->toBe(0);

    // Multi-room OTA collect with virtual card -> split per unit folio, Master pays / unit pays delta on modify.
    $otaNew = $store($channelProperty, [
        'id' => 'rev-ota-1',
        'booking_id' => 'bk-ota',
        'status' => 'new',
        'inserted_at' => '2026-12-14T09:00:00Z',
        'ota_name' => 'Booking.com',
        'currency' => 'MYR',
        'amount' => '500.00',
        'payment_collect' => 'ota',
        'guarantee' => ['is_virtual' => true, 'meta' => ['virtual_card_effective_date' => '2026-12-20']],
        'customer' => ['name' => 'Ota', 'surname' => 'Payer'],
        'rooms' => [
            [
                'room_type_id' => 'rt-'.$roomType->id,
                'rate_plan_id' => $pair->external_rate_plan_id,
                'checkin_date' => now()->addDays(2)->toDateString(),
                'checkout_date' => now()->addDays(3)->toDateString(),
                'occupancy' => ['adults' => 2],
                'amount' => '200.00',
            ],
            [
                'room_type_id' => 'rt-'.$roomType->id,
                'rate_plan_id' => $pair->external_rate_plan_id,
                'checkin_date' => now()->addDays(2)->toDateString(),
                'checkout_date' => now()->addDays(3)->toDateString(),
                'occupancy' => ['adults' => 2],
                'amount' => '300.00',
            ],
        ],
    ]);

    expect($ingest($otaNew)->ok)->toBeTrue();

    $reservation = $otaNew->refresh()->reservation;
    $payments = Payment::query()
        ->whereIn('folio_id', Folio::query()->where('reservation_id', $reservation->id)->select('id'))
        ->orderBy('id')
        ->get();

    // MasterPays is default on CreateReservation, so room charges route to Master folio -> combined 500.00 advance payment!
    expect($payments)->toHaveCount(1)
        ->and((string) $payments->first()->amount)->toBe('500.00')
        ->and($payments->first()->reference)->toContain('2026-12-20');

    // Modified higher total -> posts only +150.00 difference!
    $otaMod = $store($channelProperty, [
        'id' => 'rev-ota-2',
        'booking_id' => 'bk-ota',
        'status' => 'modified',
        'inserted_at' => '2026-12-14T10:00:00Z',
        'ota_name' => 'Booking.com',
        'currency' => 'MYR',
        'amount' => '650.00',
        'payment_collect' => 'ota',
        'customer' => ['name' => 'Ota', 'surname' => 'Payer'],
        'rooms' => [
            [
                'room_type_id' => 'rt-'.$roomType->id,
                'rate_plan_id' => $pair->external_rate_plan_id,
                'checkin_date' => now()->addDays(2)->toDateString(),
                'checkout_date' => now()->addDays(3)->toDateString(),
                'occupancy' => ['adults' => 2],
                'amount' => '350.00',
            ],
            [
                'room_type_id' => 'rt-'.$roomType->id,
                'rate_plan_id' => $pair->external_rate_plan_id,
                'checkin_date' => now()->addDays(2)->toDateString(),
                'checkout_date' => now()->addDays(3)->toDateString(),
                'occupancy' => ['adults' => 2],
                'amount' => '300.00',
            ],
        ],
    ]);

    expect($ingest($otaMod)->ok)->toBeTrue()
        ->and(Payment::query()->whereIn('folio_id', Folio::query()->where('reservation_id', $reservation->id)->select('id'))->sum('amount'))->toBe('650.00');

    // Delete OtaCollected method -> booking still saves cleanly, opens OtaPaymentNotPosted alert.
    PaymentMethod::query()->where('property_id', $property->id)->where('type', PaymentMethodType::OtaCollected)->update(['type' => PaymentMethodType::Cash]);

    $otaFailPay = $store($channelProperty, [
        'id' => 'rev-ota-fail',
        'booking_id' => 'bk-ota-fail',
        'status' => 'new',
        'ota_name' => 'Booking.com',
        'currency' => 'MYR',
        'amount' => '180.00',
        'payment_collect' => 'ota',
        'customer' => ['name' => 'Alert', 'surname' => 'Case'],
        'rooms' => [[
            'room_type_id' => 'rt-'.$roomType->id,
            'rate_plan_id' => $pair->external_rate_plan_id,
            'checkin_date' => now()->addDays(2)->toDateString(),
            'checkout_date' => now()->addDays(3)->toDateString(),
            'occupancy' => ['adults' => 1],
            'amount' => '180.00',
        ]],
    ]);

    expect($ingest($otaFailPay)->ok)->toBeTrue()
        ->and(ChannelAlert::query()->where('channel_property_id', $channelProperty->id)->where('event', ChannelAlertEvent::OtaPaymentNotPosted)->count())->toBe(1);
});
