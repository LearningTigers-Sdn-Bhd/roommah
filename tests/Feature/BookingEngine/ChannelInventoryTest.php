<?php

declare(strict_types=1);

use App\Actions\BookingEngine\ExpireBookingHolds;
use App\Actions\BookingEngine\ReleaseBookingHold;
use App\Enums\Channels\AriChangeKind;
use App\Enums\Payments\PaymentMode;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\BookingEngine\BookingHold;
use App\Models\Channels\ChannelAriChange;
use App\Services\Channels\ChannelAriValues;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\ChannelTestHelper;

beforeEach(function (): void {
    Notification::fake();
    Queue::fake([FlushChannelAriJob::class]);
    $this->site = BookingFixture::make(rooms: 1);
    $this->channel = ChannelTestHelper::synced($this->site['property']);
    ChannelTestHelper::mapPair($this->channel, $this->site['roomType'], $this->site['plan']);
});

function checkChannelInventory(array $site, int $channelId, int $count): void
{
    $change = ChannelAriChange::query()->whereNull('sent_at')->sole();

    expect($change->channel_property_id)->toBe($channelId)
        ->and($change->room_type_id)->toBe($site['roomType']->id)
        ->and($change->kind)->toBe(AriChangeKind::Availability)
        ->and($change->date_from->toDateString())->toBe(BookingFixture::ARRIVAL)
        ->and($change->date_to->toDateString())->toBe('2026-11-11');

    $values = app(ChannelAriValues::class)->availability(
        [$site['roomType']], $change->date_from, CarbonImmutable::parse(BookingFixture::DEPARTURE),
    );
    expect($values[$site['roomType']->id])->toBe([
        '2026-11-10' => ['availability' => $count],
        '2026-11-11' => ['availability' => $count],
        '2026-11-12' => ['availability' => 1],
    ]);

    // Simulate delivery between each change so an earlier row cannot hide a missing event.
    $change->update(['sent_at' => now()]);
}

test('the channel sees a hold and its release or expiry for stay nights only', function (bool $expire): void {
    paymentPlaceHold($this->site)[0]->assertCreated();
    checkChannelInventory($this->site, $this->channel->id, 0);

    if ($expire) {
        $this->travel(20)->minutes();
        expect(app(ExpireBookingHolds::class)())->toBe(1);
    } else {
        expect(app(ReleaseBookingHold::class)(BookingHold::query()->sole()))->toBeTrue();
    }

    checkChannelInventory($this->site, $this->channel->id, 1);
    expect(app(ExpireBookingHolds::class)())->toBe(0)
        ->and(ChannelAriChange::query()->whereNull('sent_at')->count())->toBe(0);
})->with([true, false]);

test('payment keeps the last room sold and cancellation returns it once to channels', function (): void {
    [$response, $token] = paymentPlaceHold($this->site);
    $response->assertCreated();
    checkChannelInventory($this->site, $this->channel->id, 0);
    $order = paymentStart($this->site, $token)->assertOk()->json('order_id');
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($order))->assertOk();
    checkChannelInventory($this->site, $this->channel->id, 0);
    paymentWebhook(PaymentMode::Test, 'order.paid', paidOrderPayload($order))->assertOk();
    expect(ChannelAriChange::query()->whereNull('sent_at')->count())->toBe(0);

    $path = "/api/booking/v1/bookings/{$token}/cancellation";
    $headers = ['Authorization' => 'Bearer '.$this->site['token'], 'Idempotency-Key' => 'cancel'];
    $this->postJson($path, ['expected_refund' => '400.00'], $headers)->assertOk();
    checkChannelInventory($this->site, $this->channel->id, 1);
    $this->postJson($path, ['expected_refund' => '400.00'], $headers)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect(ChannelAriChange::query()->whereNull('sent_at')->count())->toBe(0);
});

test('rolling back a hold rolls back the channel availability entry', function (): void {
    DB::beginTransaction();
    try {
        paymentPlaceHold($this->site)[0]->assertCreated();
        expect(ChannelAriChange::query()->count())->toBe(1);
    } finally {
        DB::rollBack();
    }

    expect(BookingHold::query()->count())->toBe(0)
        ->and(ChannelAriChange::query()->count())->toBe(0);
});
