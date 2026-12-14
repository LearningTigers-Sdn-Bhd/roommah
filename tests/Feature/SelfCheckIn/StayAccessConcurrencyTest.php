<?php

declare(strict_types=1);

use App\Actions\SelfCheckIn\IssueStayLink;
use App\Actions\SelfCheckIn\OpenStayAccess;
use App\Features\SelfCheckIn;
use App\Models\Property\Property;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;

it('allows only one worker to redeem a link across separate PostgreSQL connections', function (): void {
    AuditRace::isolated(function (): void {
        $hotel = FrontDeskTestHelper::setupProperty('2026-10-14');
        $property = $hotel['property'];
        $booking = FrontDeskTestHelper::createOvernightUnit(
            $property, $hotel['roomType'], $hotel['ratePlan'], $hotel['source'],
            '2026-10-14', '2026-10-16', $hotel['room101'],
        );
        Feature::for($property)->activate(SelfCheckIn::class);
        $token = app(IssueStayLink::class)($property, $booking['reservation']->id, $booking['unit']->id, false);
        $propertyId = $property->id;

        $results = AuditRace::run(static function () use ($propertyId, $token): string {
            Http::preventStrayRequests();
            $property = Property::query()->findOrFail($propertyId);

            return app(OpenStayAccess::class)($property, null, null, $token) === null ? 'refused' : 'redeemed';
        });

        sort($results);
        expect($results)->toBe(['redeemed', 'refused']);
        expect(BookingPreCheckInToken::query()->where('property_id', $propertyId)->sole()->redeemed_at)->not->toBeNull();
    });
});
