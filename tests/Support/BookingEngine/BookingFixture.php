<?php

declare(strict_types=1);

namespace Tests\Support\BookingEngine;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Payments\PaymentMode;
use App\Enums\Reservations\BookingSourceType;
use App\Features\BookingEngine;
use App\Integrations\Curlec\CurlecGateway;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

/**
 * A live property with one room type, one public rate plan, a published booking site, a booking client and its token.
 * The fixed clock is 2026-10-14, so the tests book 2026-11-10 for two nights.
 */
final class BookingFixture
{
    public const string ARRIVAL = '2026-11-10';

    public const string DEPARTURE = '2026-11-12';

    public const string RATE = '200.00';

    /**
     * @return array{property: Property, roomType: RoomType, plan: RatePlan, site: PropertyBookingSite, client: BookingClient, token: string, source: BookingSource, gateway: FakeCurlecGateway}
     */
    public static function make(int $rooms = 2, int $rateCents = 20000, bool $live = false, bool $published = true, string $mode = 'microsite'): array
    {
        self::configureGateway();

        $property = PropertyTestHelper::createProperty(live: true);
        BusinessDate::factory()->for($property)->create(['date' => '2026-10-14', 'status' => 'open']);
        Tax::query()->where('property_id', $property->id)->delete();

        $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'max_adults' => 2, 'max_children' => 1]);

        for ($index = 1; $index <= $rooms; $index++) {
            Room::factory()->for($property)->for($roomType)->create(['number' => (string) (100 + $index)]);
        }

        $plan = RatePlan::factory()->for($property)->create(['name' => 'Best available', 'bookable_online' => true]);
        $plan->roomTypes()->attach($roomType->id);

        for ($offset = 0; $offset < 60; $offset++) {
            Rate::factory()->forPlanAndRoom($plan, $roomType)->create([
                'date' => CarbonImmutable::parse('2026-10-14')->addDays($offset)->toDateString(),
                'amount' => number_format($rateCents / 100, 2, '.', ''),
            ]);
        }

        $attributes = [
            'charge_mode' => PolicyChargeMode::Percentage,
            'amount' => null,
            'percent' => null,
            'percent_basis' => 'booked_rate',
            'applies_to' => PolicyScope::WholeStay,
            'text_en' => 'Free before 14 days. Half the stay from 14 days. The whole stay inside 7 days.',
            'text_ms' => 'Percuma sebelum 14 hari. Separuh daripada 14 hari. Penuh dalam 7 hari.',
        ];
        $policy = RoomRevenuePolicy::query()
            ->where('property_id', $property->id)
            ->where('code', SystemTransactionCode::CancellationRevenue->value)
            ->first();

        if ($policy === null) {
            $policy = RoomRevenuePolicy::factory()->for($property)->create([
                'code' => SystemTransactionCode::CancellationRevenue->value,
                ...$attributes,
            ]);
        } else {
            $policy->update($attributes);
        }

        $policy->steps()->delete();

        foreach ([14 => '0.00', 7 => '50.00', 0 => '100.00'] as $days => $percent) {
            $policy->steps()->create(['property_id' => $property->id, 'days_before' => $days, 'percent' => $percent]);
        }

        $site = PropertyBookingSite::factory()->for($property)->create([
            'mode' => $mode,
            'payment_mode' => PaymentMode::Test,
            'published_at' => $published ? now() : null,
        ]);

        $client = $mode === 'api-only'
            ? BookingClient::factory()->apiOnly($property)->create()
            : (BookingClient::query()->where('type', 'microsite')->whereNull('revoked_at')->first()
                ?? BookingClient::factory()->create(['type' => 'microsite']));
        $token = $client->createToken('test', $client->type->abilities())->plainTextToken;

        $source = BookingSource::factory()->for($property)->create([
            'name' => 'Booking Engine',
            'type' => BookingSourceType::BookingEngine,
            'is_system' => true,
            'is_active' => true,
        ]);

        if (! $live) {
            Feature::for($property)->activate(BookingEngine::class);
        }

        $gateway = new FakeCurlecGateway;
        app()->instance(CurlecGateway::class, $gateway);

        return [
            'property' => $property->refresh(),
            'roomType' => $roomType,
            'plan' => $plan,
            'site' => $site,
            'client' => $client,
            'token' => $token,
            'source' => $source,
            'gateway' => $gateway,
        ];
    }

    /**
     * The hold body a client sends. The total is what the server priced for one room for two nights at `RATE`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function holdPayload(RoomType $roomType, RatePlan $plan, array $overrides = []): array
    {
        return array_replace([
            'arrival' => self::ARRIVAL,
            'departure' => self::DEPARTURE,
            'total' => '400.00',
            'guest' => [
                'name' => 'Aisyah Rahman',
                'email' => 'aisyah@example.com',
                'phone' => '+60123456789',
                'nationality' => 'MY',
            ],
            'lines' => [[
                'room_type_id' => $roomType->id,
                'rate_plan_id' => $plan->id,
                'adults' => 2,
                'child_ages' => [],
            ]],
        ], $overrides);
    }

    /**
     * A signed webhook request for one event.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: string, 1: array<string, string>}
     */
    public static function webhook(PaymentMode $mode, string $eventType, array $payload, ?string $eventId = null): array
    {
        $body = (string) json_encode(['event' => $eventType, ...$payload]);
        $secret = (string) config($mode === PaymentMode::Test ? 'services.curlec.test.webhook_secret' : 'services.curlec.webhook_secret');

        return [$body, [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-RAZORPAY-SIGNATURE' => hash_hmac('sha256', $body, $secret),
            'HTTP_X-RAZORPAY-EVENT-ID' => $eventId ?? 'evt_'.substr(hash('sha256', $body), 0, 16),
        ]];
    }

    private static function configureGateway(): void
    {
        config([
            'services.curlec.key_id' => 'rzp_live_key',
            'services.curlec.key_secret' => 'live_secret',
            'services.curlec.webhook_secret' => 'whsec_live',
            'services.curlec.account' => 'primary',
            'services.curlec.test.key_id' => 'rzp_test_key',
            'services.curlec.test.key_secret' => 'test_secret',
            'services.curlec.test.webhook_secret' => 'whsec_test',
        ]);
    }
}
