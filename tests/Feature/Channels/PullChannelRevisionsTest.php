<?php

declare(strict_types=1);

use App\Actions\Channels\PullChannelRevisions;
use App\Console\Commands\DispatchChannelRevisionPulls;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Channels\RevisionKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\ChannelManager;
use App\Jobs\Channels\PullChannelRevisionsJob;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\OtaChannel;
use App\Models\Rates\Rate;
use App\Models\Reservations\Reservation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'test-key',
        'services.channex.group_id' => 'test-group',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

function revisionEnvelope(string $revisionId, string $bookingId, string $status, string $insertedAt, string $externalRoomTypeId, string $externalRatePlanId, array $overrides = []): array
{
    return [
        'id' => $revisionId,
        'attributes' => array_replace_recursive([
            'booking_id' => $bookingId,
            'status' => $status,
            'inserted_at' => $insertedAt,
            'ota_name' => 'Agoda',
            'unique_id' => "AG-{$bookingId}",
            'currency' => 'MYR',
            'amount' => '240.00',
            'payment_collect' => 'property',
            'customer' => [
                'name' => 'Jane',
                'surname' => 'Doe',
                'mail' => 'jane@example.com',
                'phone' => '+60123456789',
                'country' => 'MY',
            ],
            'rooms' => [[
                'room_type_id' => $externalRoomTypeId,
                'rate_plan_id' => $externalRatePlanId,
                'checkin_date' => now()->addDays(2)->toDateString(),
                'checkout_date' => now()->addDays(4)->toDateString(),
                'occupancy' => ['adults' => 2, 'children' => 0, 'infants' => 0],
                'amount' => '240.00',
            ]],
        ], $overrides),
    ];
}

test('pull orders revisions oldest first, acknowledges after save, and ignores duplicates', function (string $createdAt) {
    OtaChannel::factory()->create(['code' => 'agoda', 'name' => 'Agoda', 'channex_code' => 'Agoda']);
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'is_other' => true]);

    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    BusinessDate::factory()->for($property)->create(['date' => now()->toDateString(), 'status' => BusinessDateStatus::Open]);
    Feature::for($property)->activate(ChannelManager::class);

    $channelProperty = ChannelTestHelper::synced($property);
    $pair = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    for ($d = 1; $d <= 6; $d++) {
        Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => now()->addDays($d)->toDateString(), 'amount' => '150.00']);
    }

    // Out-of-order feed response: modified appears before new, pull still sorts by inserted_at asc.
    Http::fake([
        'https://channex.test/api/v1/booking_revisions/feed*' => Http::response([
            'data' => [
                revisionEnvelope('rev-2', 'bk-100', 'modified', '2026-12-14T10:05:00Z', 'rt-'.$roomType->id, $pair->external_rate_plan_id, [
                    'amount' => '360.00',
                    'rooms' => [[
                        'checkin_date' => now()->addDays(2)->toDateString(),
                        'checkout_date' => now()->addDays(5)->toDateString(),
                        'amount' => '360.00',
                    ]],
                ]),
                revisionEnvelope('rev-1', 'bk-100', 'new', $createdAt, 'rt-'.$roomType->id, $pair->external_rate_plan_id),
            ],
        ]),
        'https://channex.test/api/v1/booking_revisions/*/ack' => Http::response(['meta' => ['message' => 'ok']]),
    ]);

    expect(app(PullChannelRevisions::class)($channelProperty))->toBeNull();

    expect(ChannelBookingRevision::query()->whereNotNull('acknowledged_at')->count())->toBe(2);

    // Pull again with same rev-1 -> duplicate ignored, not re-applied.
    Http::fake([
        'https://channex.test/api/v1/booking_revisions/feed*' => Http::response([
            'data' => [revisionEnvelope('rev-1', 'bk-100', 'new', $createdAt, 'rt-'.$roomType->id, $pair->external_rate_plan_id)],
        ]),
    ]);

    expect(app(PullChannelRevisions::class)($channelProperty))->toBeNull();

    expect(ChannelBookingRevision::query()->where('channel_property_id', $channelProperty->id)->count())->toBe(2)
        ->and(ChannelBookingRevision::query()->whereNotNull('acknowledged_at')->count())->toBe(2)
        ->and(Reservation::query()->where('property_id', $property->id)->count())->toBe(1);

    $rev1 = ChannelBookingRevision::query()->where('revision_id', 'rev-1')->firstOrFail();
    $rev2 = ChannelBookingRevision::query()->where('revision_id', 'rev-2')->firstOrFail();
    expect($rev1->kind)->toBe(RevisionKind::New)
        ->and($rev1->superseded)->toBeFalse()
        ->and($rev1->reservation_id)->toBe($rev2->reservation_id)
        ->and($rev2->kind)->toBe(RevisionKind::Modified)
        ->and($rev2->reservation->units()->firstOrFail()->nights()->count())->toBe(3)
        ->and($rev1->inserted_at->utc()->format('H:i'))->toBe('10:00');
})->with(['UTC' => '2026-12-14T10:00:00Z', 'offset' => '2026-12-14T18:00:00+08:00']);

test('pull returns retry delay when rate limited and command dispatches pulls only for synced properties', function () {
    $syncedProperty = PropertyTestHelper::createProperty();
    $draftProperty = PropertyTestHelper::createProperty();
    Feature::for($syncedProperty)->activate(ChannelManager::class);

    $synced = ChannelTestHelper::synced($syncedProperty);
    ChannelProperty::factory()->create(['property_id' => $draftProperty->id, 'status' => ChannelPropertyStatus::NotSynced]);

    Http::fake([
        'https://channex.test/api/v1/booking_revisions/feed*' => Http::response(['errors' => ['title' => 'Too many requests']], 429, ['Retry-After' => '45']),
    ]);

    expect(app(PullChannelRevisions::class)($synced))->toBe(45);

    Queue::fake();
    $this->artisan(DispatchChannelRevisionPulls::class)->assertSuccessful();

    Queue::assertPushed(PullChannelRevisionsJob::class, 1);
    Queue::assertPushed(PullChannelRevisionsJob::class, fn (PullChannelRevisionsJob $job): bool => $job->channelPropertyId === $synced->id);
});
