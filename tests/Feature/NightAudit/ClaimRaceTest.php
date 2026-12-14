<?php

declare(strict_types=1);

use App\Actions\NightAudit\ClaimBusinessDate;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Models\BusinessDates\BusinessDate;
use App\Models\NightAudit\NightAudit;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
});

/** @return array{Property, BusinessDate} */
function dueClaimFixture(): array
{
    ['property' => $property, 'businessDate' => $date] = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property->settings()->update(['auto_audit_enabled' => true, 'audit_time' => '02:00']);

    return [$property, $date];
}

function competingClaims(Property $property, BusinessDate $date, AuditTrigger $second, ?int $resumeAttempt = null): NightAudit
{
    $propertyId = $property->id;
    $dateId = $date->id;
    $actors = [
        PropertyTestHelper::addStaff($property)->id,
        $second === AuditTrigger::Manual ? PropertyTestHelper::addStaff($property)->id : null,
    ];

    $results = AuditRace::run(static function (int $worker) use ($propertyId, $dateId, $actors, $second, $resumeAttempt): string {
        $property = Property::query()->findOrFail($propertyId);
        $actor = $actors[$worker] === null ? null : User::query()->findOrFail($actors[$worker]);
        $trigger = $worker === 0 ? AuditTrigger::Manual : $second;

        return app(ClaimBusinessDate::class)($property, $dateId, $trigger, $actor, resumeAttempt: $resumeAttempt)->owner_token;
    }, atTransaction: true);

    $audit = NightAudit::query()->where('property_id', $propertyId)->sole();
    expect($results)->toEqualCanonicalizing([$audit->owner_token, 'refused:already_running']);
    $winner = $results[0] === $audit->owner_token ? 0 : 1;
    expect($audit->business_date_id)->toBe($dateId)
        ->and($audit->status)->toBe(AuditStatus::Running)
        ->and($audit->trigger)->toBe($winner === 0 ? AuditTrigger::Manual : $second)
        ->and($audit->run_by)->toBe($actors[$winner])
        ->and($date->refresh()->status)->toBe(BusinessDateStatus::Auditing);

    $claim = $audit->steps()->where('property_id', $propertyId)->sole();
    expect($claim->step)->toBe(AuditStep::ClaimBusinessDate)
        ->and($claim->status)->toBe(AuditStepStatus::Completed);

    return $audit;
}

test('only one concurrent start claims the date for :dataset', function (AuditTrigger $second): void {
    AuditRace::isolated(static function () use ($second): void {
        [$property, $date] = dueClaimFixture();

        $audit = competingClaims($property, $date, $second);

        expect($audit->attempt)->toBe(1)
            ->and(Activity::query()->where('property_id', $property->id)->where('event', 'night-audit.started')->count())->toBe(1);
    });
})->with([
    'two owners' => [AuditTrigger::Manual],
    'an owner and the scheduler' => [AuditTrigger::Scheduled],
]);

test('only one concurrent resumption takes ownership of the failed audit', function (): void {
    AuditRace::isolated(static function (): void {
        [$property, $date] = dueClaimFixture();
        $failed = app(ClaimBusinessDate::class)($property, $date->id, AuditTrigger::Manual, PropertyTestHelper::addStaff($property));
        $failed->update(['status' => AuditStatus::Failed]);
        $claimId = $failed->steps()->where('property_id', $property->id)->sole()->id;

        $audit = competingClaims($property, $date, AuditTrigger::Manual, $failed->attempt);

        expect($audit->id)->toBe($failed->id)
            ->and($audit->owner_token)->not->toBe($failed->owner_token)
            ->and($audit->attempt)->toBe(2)
            ->and($audit->steps()->where('property_id', $property->id)->sole()->id)->toBe($claimId)
            ->and(Activity::query()->where('property_id', $property->id)->where('event', 'night-audit.resumed')->count())->toBe(1);
    });
});
