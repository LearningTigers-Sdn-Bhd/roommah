<?php

declare(strict_types=1);

use App\Actions\NightAudit\ClaimBusinessDate;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditTrigger;
use App\Exceptions\ActionRefused;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('the claim locks the intended date and refuses a duplicate or a foreign date', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $ctx = FrontDeskTestHelper::setupProperty();
    $other = FrontDeskTestHelper::setupProperty();
    $actor = PropertyTestHelper::addStaff($ctx['property']);
    $claim = app(ClaimBusinessDate::class);

    expect(fn () => $claim($ctx['property'], $other['businessDate']->id, AuditTrigger::Manual, $actor))
        ->toThrow(ActionRefused::class, 'The business date has changed.');
    expect($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Open);

    $audit = $claim($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor);
    expect($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Auditing)
        ->and($audit->status)->toBe(AuditStatus::Running)
        ->and($audit->steps()->sole()->step)->toBe(AuditStep::ClaimBusinessDate);
    expect(fn () => $claim($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor))
        ->toThrow(ActionRefused::class, 'An audit already owns');
    expect($other['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Open);
});

test('a claim without a current date writes no audit', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $actor = PropertyTestHelper::addStaff($property);
    expect(fn () => app(ClaimBusinessDate::class)($property, 1, AuditTrigger::Manual, $actor))
        ->toThrow(ActionRefused::class, 'Open a business date');
    expect(NightAudit::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('a claim rolls back ownership and status if its checkpoint write fails', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $ctx = FrontDeskTestHelper::setupProperty();
    $actor = PropertyTestHelper::addStaff($ctx['property']);
    $event = 'eloquent.creating: '.NightAuditStep::class;
    Event::listen($event, fn () => throw new RuntimeException('claim write failed'));

    try {
        expect(fn () => app(ClaimBusinessDate::class)($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor))
            ->toThrow(RuntimeException::class, 'claim write failed');
    } finally {
        Event::forget($event);
    }

    expect($ctx['businessDate']->fresh()->status)->toBe(BusinessDateStatus::Open)
        ->and(NightAudit::query()->where('property_id', $ctx['property']->id)->exists())->toBeFalse();
    expect(app(ClaimBusinessDate::class)($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $actor)->status)
        ->toBe(AuditStatus::Running);
});
