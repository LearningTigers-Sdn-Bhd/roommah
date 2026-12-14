<?php

declare(strict_types=1);

use App\Actions\Owners\IssueOwnerStatement;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\AuditRace;
use Tests\Support\OwnersTestHelper;

test('two staff issuing the same month at the same moment create exactly one active statement', function () {
    AuditRace::isolated(static function (): void {
        ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world(1);
        OwnersTestHelper::openDate($property, '2026-04-10');
        $owner = OwnersTestHelper::owner($property);
        OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-01-01');
        OwnersTestHelper::night($property, $rooms[0], '2026-03-02', '2026-03-04', '100.00');
        $second = User::factory()->create();
        [$propertyId, $ownerId, $actors] = [$property->id, $owner->id, [$staff->id, $second->id]];

        $results = AuditRace::run(static function (int $worker) use ($propertyId, $ownerId, $actors): string {
            $statement = app(IssueOwnerStatement::class)(
                User::query()->findOrFail($actors[$worker]),
                Property::query()->findOrFail($propertyId),
                UnitOwner::query()->findOrFail($ownerId),
                CarbonImmutable::parse('2026-03-01'),
                0,
            );

            return 'issued:'.$statement->revision;
        }, atTransaction: true);

        sort($results);
        expect($results)->toBe(['issued:1', 'refused:statement_stale'])
            ->and(OwnerStatement::query()->where('status', 'issued')->count())->toBe(1)
            ->and(OwnerStatement::query()->count())->toBe(1);
    });
});
