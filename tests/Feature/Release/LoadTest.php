<?php

declare(strict_types=1);

use App\Actions\Reservations\CreateBooking;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReleaseLoadSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('load fixtures refuse non-testing environments before writing', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    expect(fn () => (new ReleaseLoadSeeder)->run())->toThrow(LogicException::class);
});

test('two years of closed stays balance across one hundred rooms', function (): void {
    $this->seed(ReleaseLoadSeeder::class);
    $property = Property::query()->sole();
    $days = (int) now()->subYearsNoOverflow(2)->diffInDays(now());
    foreach (['rooms' => 100, 'night_audits' => $days, 'reservations' => 10 * $days, 'folios' => 10 * $days, 'payments' => 10 * $days] as $table => $count) {
        expect(DB::table($table)->where('property_id', $property->id)->count())->toBe($count);
    }
    expect(DB::table('folio_lines')->where('property_id', $property->id)->select('folio_id')->groupBy('folio_id')->havingRaw('sum(amount) <> 0')->exists())->toBeFalse();
});

test('two staff starting transactions together cannot both sell the last room', function (): void {
    AuditRace::isolated(static function (): void {
        $world = FrontDeskTestHelper::setupProperty();
        $property = $world['property'];
        $propertyId = $property->id;
        $staff = [PropertyTestHelper::addStaff($property)->id, PropertyTestHelper::addStaff($property)->id];
        $type = $world['roomType']->id;
        $plan = $world['ratePlan']->id;
        $source = $world['source']->id;
        FrontDeskTestHelper::createOvernightUnit($property, $world['roomType'], $world['ratePlan'], $world['source'], '2026-06-10', '2026-06-11', $world['room101']);
        $results = AuditRace::run(static function (int $index) use ($propertyId, $staff, $type, $plan, $source): string {
            $result = app(CreateBooking::class)(User::findOrFail($staff[$index]), Property::findOrFail($propertyId), new NewBookingData(
                bookingSource: BookingSource::where('property_id', $propertyId)->findOrFail($source),
                units: [new NewUnitData(roomTypeId: $type, ratePlanId: $plan, arrivalDate: CarbonImmutable::parse('2026-06-10'), departureDate: CarbonImmutable::parse('2026-06-11'), adults: 1)],
                guests: [new NewBookingGuestData(profile: ['full_name' => 'Test guest '.$index, 'nationality_code' => 'MY'], unitIndex: 0)],
            ));

            return $result->refusal ?? 'won';
        }, atTransaction: true);

        expect($results)->toEqualCanonicalizing(['won', 'not_available'])
            ->and($property->reservations()->count())->toBe(2);
    });
});
