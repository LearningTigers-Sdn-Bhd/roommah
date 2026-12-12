<?php

declare(strict_types=1);

use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BookingSourceType;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

test('two independent PostgreSQL connections competing for the last room through CreateBooking yield exactly one winner', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct');

    try {
        $user = User::factory()->create();
        $property = Property::factory()->live()->create();
        PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
        BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);
        $roomType = RoomType::factory()->for($property)->create(['max_adults' => 2, 'max_children' => 1]);
        $room = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $roomType->id, 'number' => '101']);
        $plan = RatePlan::factory()->for($property)->create(['pricing_basis' => PricingBasis::PerRoom]);
        $plan->roomTypes()->attach($roomType->id);
        foreach (['2026-12-20', '2026-12-21'] as $date) {
            Rate::factory()->create([
                'property_id' => $property->id,
                'rate_plan_id' => $plan->id,
                'room_type_id' => $roomType->id,
                'date' => $date,
                'amount' => '200.00',
            ]);
        }
        $source = BookingSource::factory()->for($property)->create([
            'type' => BookingSourceType::Direct,
            'is_active' => true,
        ]);
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Carbon::setTestNow(Carbon\CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));

$property = App\Models\Property\Property::query()->findOrFail((int) $argv[1]);
$roomTypeId = (int) $argv[2];
$ratePlanId = (int) $argv[3];
$source = App\Models\Reservations\BookingSource::query()->findOrFail((int) $argv[4]);
$user = App\Models\User::query()->findOrFail((int) $argv[5]);
$barrierFile = $argv[6];
$guestName = $argv[7];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$action = $app->make(App\Actions\Reservations\CreateBooking::class);
$result = $action($user, $property, new App\Data\Reservations\NewBookingData(
    bookingSource: $source,
    units: [
        new App\Data\Reservations\NewUnitData(
            roomTypeId: $roomTypeId,
            ratePlanId: $ratePlanId,
            arrivalDate: Carbon\CarbonImmutable::parse('2026-12-20'),
            departureDate: Carbon\CarbonImmutable::parse('2026-12-22'),
            adults: 2,
        ),
    ],
    guests: [
        new App\Data\Reservations\NewBookingGuestData(
            profile: ['full_name' => $guestName, 'nationality_code' => 'MY'],
            unitIndex: 0,
        ),
    ],
));

echo $result->isRefused() ? 'REFUSED:'.$result->refusal : 'WON:'.$result->reservation->id;
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_booking_race_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => $database,
        ]);

        $base = [
            PHP_BINARY,
            '-r',
            $script,
            (string) $property->id,
            (string) $roomType->id,
            (string) $plan->id,
            (string) $source->id,
            (string) $user->id,
            (string) $barrierFile,
        ];

        $p1 = new Process([...$base, 'Guest One'], base_path(), $env);
        $p2 = new Process([...$base, 'Guest Two'], base_path(), $env);

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $out1 = trim($p1->getOutput());
        $out2 = trim($p2->getOutput());
        $outputs = [$out1, $out2];
        sort($outputs);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($outputs[0])->toBe('REFUSED:not_available')
            ->and($outputs[1])->toStartWith('WON:')
            ->and($direct->table('reservations')->where('property_id', $property->id)->count())->toBe(1)
            ->and($direct->table('guests')->where('property_id', $property->id)->count())->toBe(1);
    } finally {
        @unlink((string) $barrierFile);

        $direct->table('activity_log')->where('property_id', $property->id)->delete();
        $direct->table('unit_guests')->whereIn('reservation_unit_id', function ($q) use ($property): void {
            $q->select('id')->from('reservation_units')->where('property_id', $property->id);
        })->delete();
        $direct->table('unit_nights')->whereIn('reservation_unit_id', function ($q) use ($property): void {
            $q->select('id')->from('reservation_units')->where('property_id', $property->id);
        })->delete();
        $direct->table('reservation_units')->where('property_id', $property->id)->delete();
        $direct->table('reservations')->where('property_id', $property->id)->delete();
        $direct->table('document_sequences')->where('property_id', $property->id)->delete();
        $direct->table('property_document_prefix_histories')->where('property_id', $property->id)->delete();
        $direct->table('booking_sources')->where('property_id', $property->id)->delete();
        $direct->table('guests')->where('property_id', $property->id)->delete();
        $direct->table('rates')->where('property_id', $property->id)->delete();
        $direct->table('rate_plan_room_types')->where('rate_plan_id', $plan->id)->delete();
        $direct->table('rate_plans')->where('property_id', $property->id)->delete();
        $direct->table('room_statuses')->where('room_id', $room->id)->delete();
        $direct->table('rooms')->where('property_id', $property->id)->delete();
        $direct->table('room_types')->where('property_id', $property->id)->delete();
        $direct->table('business_dates')->where('property_id', $property->id)->delete();
        $direct->table('property_settings')->where('property_id', $property->id)->delete();
        $direct->table('property_licences')->where('property_id', $property->id)->delete();
        $direct->table('properties')->where('id', $property->id)->delete();
        $direct->table('users')->where('id', $user->id)->delete();
        DB::purge('pgsql_direct');
    }
});
