<?php

declare(strict_types=1);

use App\Actions\NightAudit\RunNightAudit;
use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Property\MissedArrivalPolicy;
use App\Enums\Property\OverdueDeparturePolicy;
use App\Enums\Reservations\UnitStatus;
use App\Jobs\NightAudit\NotifyNightAuditResultJob;
use App\Models\Catalogues\ChargeItem;
use App\Models\NightAudit\NightAuditStep;
use App\Models\Reservations\UnitAddOn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('interruption at each checkpoint recovers the clean ledger and daily figures', function (AuditStep $boundary): void {
    Queue::fake([NotifyNightAuditResultJob::class]);
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $actor = PropertyTestHelper::addStaff($p);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $p->settings()->update(['missed_arrival_policy' => MissedArrivalPolicy::MarkNoShow, 'overdue_departure_policy' => OverdueDeparturePolicy::ExtendOneNight]);
    $p->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue)->firstOrFail()->update(['charge_mode' => PolicyChargeMode::FixedAmount, 'amount' => '25.00']);
    $make = fn ($arrival, $departure, $room, $status) => FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], $arrival, $departure, $room, status: $status)['unit'];
    $missed = $make('2026-06-10', '2026-06-11', null, UnitStatus::Confirmed);
    $extended = $make('2026-06-09', '2026-06-10', $ctx['room101'], UnitStatus::CheckedIn);
    $stay = $make('2026-06-10', '2026-06-12', $ctx['room102'], UnitStatus::CheckedIn);
    UnitAddOn::factory()->for($stay, 'reservationUnit')->for(ChargeItem::factory()->for($p))->create(['service_date' => '2026-06-10']);
    $run = app(RunNightAudit::class);
    $execute = fn (?int $attempt = null) => $run($p, $ctx['businessDate']->id, AuditTrigger::Manual, $actor, resumeAttempt: $attempt);
    $state = function () use ($p, $missed, $extended) {
        $ledger = DB::table('folio_lines')->where('property_id', $p->id)->orderBy('id')
            ->get(['transaction_code_id', 'posting_date', 'service_date', 'kind', 'amount', 'idempotency_key'])->map(function ($line) {
                // A rolled-back extension allocates a fresh unit-night sequence number.
                $line->idempotency_key = preg_replace('/^night:\d+/', 'night:*', $line->idempotency_key);

                return (array) $line;
            })->all();
        $stats = DB::table('daily_statistics')->where('property_id', $p->id)->sole();
        unset($stats->id,$stats->created_at,$stats->updated_at);

        return [$ledger, (array) $stats, $missed->fresh()->status, $extended->fresh()->departure_date->toDateString(),
            $p->businessDates()->current()->sole()->date->toDateString()];
    };
    DB::beginTransaction();
    try {
        expect($execute()->status)->toBe(AuditStatus::Completed);
        $clean = $state();
    } finally {
        DB::rollBack();
    }
    Queue::assertNotPushed(NotifyNightAuditResultJob::class);
    $event = 'eloquent.saving: '.NightAuditStep::class;
    Event::listen($event, static function (NightAuditStep $step) use ($boundary): void {
        if ($step->step === $boundary && $step->status === AuditStepStatus::Completed) {
            throw new RuntimeException('Simulated checkpoint failure');
        }
    });
    try {
        if ($boundary === AuditStep::ClaimBusinessDate) {
            expect(fn () => $execute())->toThrow(RuntimeException::class, 'Simulated checkpoint failure');
            $attempt = null;
        } else {
            $failed = $execute();
            expect($failed->status)->toBe(AuditStatus::Failed);
            $attempt = $failed->attempt;
        }
    } finally {
        Event::forget($event);
    }
    expect($execute($attempt)->status)->toBe(AuditStatus::Completed)
        ->and($state())->toEqual($clean);
})->with(AuditStep::cases());
