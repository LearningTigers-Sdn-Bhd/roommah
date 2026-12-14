<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\OwnerStatementStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Owners\OwnerPaymentReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class VoidOwnerStatement
{
    public function __construct(
        private readonly OwnerPaymentReader $payments,
        private readonly LogOwnerEvent $log,
    ) {}

    /**
     * Withdraws the latest issued revision of a month. The row and its figures stay, marked Voided with who and why, and
     * the owner stops seeing it. It is refused while the month's payment shows money moving or paid, so a payment never
     * hangs on a withdrawn statement: record the return first. A voided month is issued again as the next revision, and
     * its payment entries stay because they belong to the owner and the month.
     */
    public function __invoke(User $actor, Property $property, UnitOwner $unitOwner, CarbonImmutable $month, int $expectedRevision, string $reason): void
    {
        DB::transaction(function () use ($actor, $property, $unitOwner, $month, $expectedRevision, $reason): void {
            $owner = UnitOwner::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($unitOwner->id);
            $statement = OwnerStatement::query()->where('property_id', $property->id)->where('unit_owner_id', $owner->id)
                ->forMonth($month)->orderByDesc('revision')->lockForUpdate()->first();

            if (! $statement instanceof OwnerStatement || $statement->revision !== $expectedRevision) {
                throw ActionRefused::because(__('This statement has changed. Refresh the page and try again.'), 'statement_stale', 409);
            }

            if ($statement->status !== OwnerStatementStatus::Issued) {
                throw ActionRefused::because(__('Only an issued statement can be voided.'), 'statement_not_issued');
            }

            $payment = $this->payments->history($owner, $month)->first();

            if ($payment !== null && $payment->status->holdsMoney()) {
                throw ActionRefused::because(__('Record the payment as returned before you void this statement.'), 'statement_has_payment');
            }

            $statement->forceFill([
                'status' => OwnerStatementStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ])->save();

            ($this->log)($owner, $actor, $property->id, 'owner-statement.voided', 'Owner statement voided', [
                'month' => $month->format('Y-m'),
                'revision' => $statement->revision,
            ]);
        });
    }
}
