<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\OwnerStatementRowStatus;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Owners\OwnerStatementCalculator;
use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\OwnerStatementMonth;
use Carbon\CarbonImmutable;

final class IssueAllOwnerStatements
{
    public function __construct(
        private readonly CurrentBusinessDate $businessDates,
        private readonly OwnerStatementDirectory $directory,
        private readonly OwnerStatementCalculator $calculator,
        private readonly IssueOwnerStatement $issue,
        private readonly LogOwnerEvent $log,
    ) {}

    /**
     * Issues every owner whose month is Not issued or Out of date. Up-to-date, voided and in-progress rows are skipped:
     * a void is an explicit decision and is only undone by reissuing that one statement. Each owner is its own
     * transaction, so a refusal for one owner leaves the others issued. The costs and base are read once for all.
     *
     * @return array{issued: int, skipped: int, refusals: list<array{ownerName: string, message: string}>}
     */
    public function __invoke(User $actor, Property $property, CarbonImmutable $month): array
    {
        $businessDate = $this->businessDates->date($property);

        if ($businessDate === null || ! OwnerStatementMonth::isCompleted($month, $businessDate)) {
            throw ActionRefused::because(__('Only completed months can be issued.'), 'statement_month_open');
        }

        $owners = $this->directory->owners($property, $month)->keyBy('id');
        $context = $this->calculator->context($property->id, $month);
        $issued = 0;
        $skipped = 0;
        $refusals = [];

        foreach ($this->directory->rows($property, $owners, $month, $businessDate) as $row) {
            if (! in_array($row->status, [OwnerStatementRowStatus::NotIssued, OwnerStatementRowStatus::OutOfDate], true)) {
                $skipped++;

                continue;
            }

            try {
                ($this->issue)($actor, $property, $owners[$row->unitOwnerId], $month, $row->revision ?? 0, $context);
                $issued++;
            } catch (ActionRefused $refusal) {
                $refusals[] = ['ownerName' => $row->ownerName, 'message' => $refusal->getMessage()];
            }
        }

        if ($issued > 0) {
            ($this->log)($property, $actor, $property->id, 'owner-statement.issued-all', 'Owner statements issued', [
                'month' => $month->format('Y-m'),
                'issued' => $issued,
                'skipped' => $skipped,
                'refused' => count($refusals),
            ]);
        }

        return ['issued' => $issued, 'skipped' => $skipped, 'refusals' => $refusals];
    }
}
