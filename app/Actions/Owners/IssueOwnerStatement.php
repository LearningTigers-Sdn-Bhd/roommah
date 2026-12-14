<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\OwnerStatementStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Owners\OwnerStatementCalculator;
use App\Services\Owners\OwnerStatementMonth;
use App\Services\Owners\StatementContext;
use App\Services\Owners\StatementSnapshot;
use App\Services\Owners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class IssueOwnerStatement
{
    private const int MAX_REVISION = 32767;

    public function __construct(
        private readonly CurrentBusinessDate $businessDates,
        private readonly OwnerStatementCalculator $calculator,
        private readonly LogOwnerEvent $log,
    ) {}

    /**
     * Freezes an owner's completed month as the next revision. The owner row is locked, the same lock a share change
     * takes, so the snapshot never mixes old and new shares. `$expectedRevision` is the latest revision the user saw
     * (0 when none), so two people issuing at once, or a stale page, issue only once. The previous revision becomes
     * Superseded. After a void the next revision is a reissue.
     *
     * @param  StatementContext|null  $context  Shared costs and base when many owners are issued together.
     */
    public function __invoke(
        User $actor,
        Property $property,
        UnitOwner $unitOwner,
        CarbonImmutable $month,
        int $expectedRevision,
        ?StatementContext $context = null,
    ): OwnerStatement {
        $month = $month->startOfMonth();

        try {
            return DB::transaction(fn (): OwnerStatement => $this->issue($actor, $property, $unitOwner, $month, $expectedRevision, $context));
        } catch (QueryException $exception) {
            // The one-issued-per-month index is the last guard against two requests that slipped past the lock.
            throw ($exception->errorInfo[0] ?? null) === '23505' ? $this->stale() : $exception;
        }
    }

    private function issue(User $actor, Property $property, UnitOwner $unitOwner, CarbonImmutable $month, int $expectedRevision, ?StatementContext $context): OwnerStatement
    {
        $owner = UnitOwner::query()->where('property_id', $property->id)->lockForUpdate()->find($unitOwner->id);

        if (! $owner instanceof UnitOwner) {
            throw ActionRefused::because(__('This owner does not belong to the property.'), 'statement_owner');
        }

        $businessDate = $this->businessDates->date($property);

        if ($businessDate === null || ! OwnerStatementMonth::isCompleted($month, $businessDate)) {
            throw ActionRefused::because(__('Only completed months can be issued.'), 'statement_month_open');
        }

        $latest = OwnerStatement::query()->where('property_id', $property->id)->where('unit_owner_id', $owner->id)
            ->forMonth($month)->orderByDesc('revision')->lockForUpdate()->first();
        $current = $latest instanceof OwnerStatement ? $latest->revision : 0;

        if ($expectedRevision !== $current) {
            throw $this->stale();
        }

        if ($current >= self::MAX_REVISION) {
            throw ActionRefused::because(__('This statement has reached its revision limit.'), 'statement_revision_limit');
        }

        if (UnitOwnerScope::contractsFor($property->id, [$owner->id], $month)->isEmpty()) {
            throw ActionRefused::because(__('This owner held no units in this month.'), 'statement_no_units');
        }

        $issuedAt = $businessDate->setTimeFrom(now());

        if ($latest?->status === OwnerStatementStatus::Issued) {
            $latest->forceFill(['status' => OwnerStatementStatus::Superseded, 'superseded_at' => $issuedAt])->save();
        }

        $statement = $this->store($actor, $property, $owner, $month, $current + 1, $issuedAt, $context);

        ($this->log)($owner, $actor, $property->id, $current === 0 ? 'owner-statement.issued' : 'owner-statement.reissued', $current === 0 ? 'Owner statement issued' : 'Owner statement reissued', [
            'month' => $month->format('Y-m'),
            'revision' => $statement->revision,
        ]);

        return $statement;
    }

    private function store(User $actor, Property $property, UnitOwner $owner, CarbonImmutable $month, int $revision, CarbonImmutable $issuedAt, ?StatementContext $context): OwnerStatement
    {
        $figures = $this->calculator->forOwner($owner, $month, $context);
        $currency = $property->settings->currency;

        $statement = new OwnerStatement([]);
        $statement->forceFill([
            'property_id' => $property->id,
            'unit_owner_id' => $owner->id,
            'month' => $month->toDateString(),
            'revision' => $revision,
            'status' => OwnerStatementStatus::Issued,
            'revenue_base' => $figures->revenueBase,
            'total_revenue' => $figures->revenue,
            'total_costs' => $figures->costs,
            'total_net' => $figures->net,
            'owner_amount' => $figures->ownerAmount,
            'operator_amount' => $figures->operatorAmount,
            'currency' => $currency,
            'snapshot' => StatementSnapshot::build($property, $owner, $figures, $currency),
            'issued_at' => $issuedAt,
            'issued_by' => $actor->id,
        ])->save();

        return $statement;
    }

    private function stale(): ActionRefused
    {
        return ActionRefused::because(__('This statement has changed. Refresh the page and try again.'), 'statement_stale', 409);
    }
}
