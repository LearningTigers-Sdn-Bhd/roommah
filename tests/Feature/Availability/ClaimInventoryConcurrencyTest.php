<?php

declare(strict_types=1);

use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

test('two independent PostgreSQL connections competing for the last room result in exactly one winner', function (): void {
    $database = (string) config('database.connections.pgsql.database');
    config(['database.connections.pgsql_direct' => config('database.connections.pgsql')]);
    $direct = DB::connection('pgsql_direct');

    $previousDefault = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_direct');

    try {
        $user = User::factory()->create();
        $property = Property::factory()->create();
        $roomType = RoomType::factory()->create(['property_id' => $property->id]);
        $room = Room::factory()->create([
            'property_id' => $property->id,
            'room_type_id' => $roomType->id,
        ]);
        $ratePlan = RatePlan::factory()->create(['property_id' => $property->id]);
        $source = BookingSource::factory()->create(['property_id' => $property->id]);
    } finally {
        DB::setDefaultConnection($previousDefault);
    }

    $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$roomType = App\Models\Rooms\RoomType::query()->findOrFail((int) $argv[1]);
$ratePlanId = (int) $argv[2];
$sourceId = (int) $argv[3];
$userId = (int) $argv[4];
$roomId = (int) $argv[5];
$barrierFile = $argv[6];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$claimer = $app->make(App\Actions\Availability\ClaimInventory::class);
$arrival = Carbon\CarbonImmutable::parse('2026-12-20');
$departure = Carbon\CarbonImmutable::parse('2026-12-22');

try {
    $claimer($roomType, $arrival, $departure, 1, static function (App\Models\Rooms\RoomType $locked) use ($ratePlanId, $sourceId, $userId, $roomId): int {
        usleep(120000);
        $guest = App\Models\Guests\Guest::factory()->create(['property_id' => $locked->property_id]);
        $reservation = App\Models\Reservations\Reservation::factory()->create([
            'property_id' => $locked->property_id,
            'booker_guest_id' => $guest->id,
            'booking_source_id' => $sourceId,
            'created_by' => $userId,
        ]);
        $unit = App\Models\Reservations\ReservationUnit::factory()->create([
            'property_id' => $locked->property_id,
            'reservation_id' => $reservation->id,
            'room_type_id' => $locked->id,
            'rate_plan_id' => $ratePlanId,
            'arrival_date' => '2026-12-20',
            'departure_date' => '2026-12-22',
        ]);
        foreach (['2026-12-20', '2026-12-21'] as $night) {
            App\Models\Reservations\UnitNight::factory()->create([
                'reservation_unit_id' => $unit->id,
                'date' => $night,
                'rate_plan_id' => $ratePlanId,
                'room_id' => $roomId,
            ]);
        }

        return $unit->id;
    });
    echo 'WON';
} catch (App\Exceptions\ActionRefused $e) {
    echo 'REFUSED:'.$e->errorCode;
}
PHP;

    $barrierFile = tempnam(sys_get_temp_dir(), 'rm_claim_barrier_');
    expect($barrierFile)->toBeString();

    try {
        $env = array_merge($_ENV, [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => $database,
        ]);

        $args = [
            PHP_BINARY,
            '-r',
            $script,
            (string) $roomType->id,
            (string) $ratePlan->id,
            (string) $source->id,
            (string) $user->id,
            (string) $room->id,
            (string) $barrierFile,
        ];

        $p1 = new Process($args, base_path(), $env);
        $p2 = new Process($args, base_path(), $env);

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $results = [trim($p1->getOutput()), trim($p2->getOutput())];
        sort($results);

        expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
            ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
            ->and($results)->toBe(['REFUSED:insufficient_availability', 'WON'])
            ->and($direct->table('reservation_units')->where('room_type_id', $roomType->id)->count())->toBe(1);
    } finally {
        @unlink((string) $barrierFile);

        $direct->table('unit_nights')->whereIn('reservation_unit_id', function ($q) use ($property): void {
            $q->select('id')->from('reservation_units')->where('property_id', $property->id);
        })->delete();
        $direct->table('reservation_units')->where('property_id', $property->id)->delete();
        $direct->table('reservations')->where('property_id', $property->id)->delete();
        $direct->table('booking_sources')->where('property_id', $property->id)->delete();
        $direct->table('guests')->where('property_id', $property->id)->delete();
        $direct->table('rate_plans')->where('property_id', $property->id)->delete();
        $direct->table('room_statuses')->where('room_id', $room->id)->delete();
        $direct->table('rooms')->where('property_id', $property->id)->delete();
        $direct->table('room_types')->where('property_id', $property->id)->delete();
        $direct->table('property_settings')->where('property_id', $property->id)->delete();
        $direct->table('property_licences')->where('property_id', $property->id)->delete();
        $direct->table('properties')->where('id', $property->id)->delete();
        $direct->table('users')->where('id', $user->id)->delete();
        DB::purge('pgsql_direct');
    }
});
