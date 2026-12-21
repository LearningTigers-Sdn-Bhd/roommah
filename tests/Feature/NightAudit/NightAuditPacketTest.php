<?php

declare(strict_types=1);

use App\Actions\NightAudit\RunNightAudit;
use App\Data\Reports\ReportFilters;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Staff\DefaultRoleEnum;
use App\Services\Reports\NightAuditHistoryReport;
use Carbon\CarbonImmutable;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
});

test('the packet of a completed date is a PDF, and other dates and properties are 404', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $property = $ctx['property'];
    $other = FrontDeskTestHelper::setupProperty('2026-06-10')['property'];
    $owner = PropertyTestHelper::addStaff($property);
    app(RunNightAudit::class)($property, $ctx['businessDate']->id, AuditTrigger::Manual, $owner);
    $url = static fn (string $code, string $date): string => '/p/'.$code.'/reports/night-audit-history/'.$date.'/packet';

    $this->actingAs($owner)->get($url($property->code, '2026-06-10'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get($url($property->code, '2026-06-09'))->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($other))->get($url($other->code, '2026-06-10'))->assertNotFound();
});

test('the packet needs reports.view', function (): void {
    $property = FrontDeskTestHelper::setupProperty('2026-06-10')['property'];

    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))
        ->get('/p/'.$property->code.'/reports/night-audit-history/2026-06-10/packet')->assertForbidden();
});

test('the history report carries the packet date for completed audits only', function (): void {
    $ctx = FrontDeskTestHelper::setupProperty('2026-06-10');
    $owner = PropertyTestHelper::addStaff($ctx['property']);
    app(RunNightAudit::class)($ctx['property'], $ctx['businessDate']->id, AuditTrigger::Manual, $owner);
    $filters = new ReportFilters('2026-06-01', '2026-06-30');

    $rows = app(NightAuditHistoryReport::class)->rows($ctx['property'], $filters);

    expect($rows[0]->cells()['packet_date'])->toBe('2026-06-10');
});
