<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reverses a root folio line and all of its unreversed descendants (discounts, taxes, nested taxes)
 * atomically under a single posting_group UUID and locked open business date.
 */
final class ReverseLine
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(?User $actor, FolioLine $line): PostingResult
    {
        return DB::transaction(function () use ($actor, $line): PostingResult {
            $current = FolioLine::query()->where('property_id', $line->property_id)->findOrFail($line->id);

            if ($actor !== null && ! $this->staffProperties->mayWorkAt($actor, $current->property_id)) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $businessDate = $this->openBusinessDate->lockForProperty($current->property_id);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $folioIds = $this->collectAffectedFolioIds($current);

            $folios = Folio::query()
                ->where('property_id', $current->property_id)
                ->whereIn('id', $folioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folio = $folios->get($current->folio_id);

            if (! $folio instanceof Folio) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            if ($current->parent_line_id !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_LINE_IS_CHILD);
            }

            if ($current->reversal()->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_ALREADY_REVERSED);
            }

            if ($current->reversal_of_id !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_LINE_IS_REVERSAL);
            }

            // A city ledger line has no payment row. It only sits on an Open folio once its invoice is void.
            if ($current->payment()->exists() || ($current->kind === TransactionKind::Payment && ! $this->isCityLedgerLine($current))) {
                return PostingResult::refused(PostingResult::REFUSAL_PAYMENT_LINE);
            }

            foreach ($folios as $affectedFolio) {
                if ($affectedFolio->status !== FolioStatus::Open) {
                    return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }

            $lines = $this->post($actor, $current, $businessDate->toDateString(), null);

            activity()
                ->performedOn($folio->loadMissing('reservation')->reservation)
                ->causedBy($actor)
                ->event('folio.line_reversed')
                ->withProperties([
                    'property_id' => $folio->property_id,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'reversal_line_id' => $lines[0]->id,
                    'posting_group' => $lines[0]->posting_group,
                    'amount' => $lines[0]->amount,
                    'posting_date' => $businessDate->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($folio): void {
                    $activity->property_id = $folio->property_id;
                })
                ->log('Folio line reversed');

            return PostingResult::posted($lines);
        });
    }

    private function isCityLedgerLine(FolioLine $line): bool
    {
        return TransactionCode::query()
            ->whereKey($line->transaction_code_id)
            ->where('system_key', SystemTransactionCode::DirectBillPayment->value)
            ->exists();
    }

    /**
     * Write the reversal of a line and all its unreversed descendants inside an existing transaction.
     *
     * @return non-empty-list<FolioLine>
     */
    public function post(?User $actor, FolioLine $line, string $postingDate, ?string $transferGroupId = null, ?string $postingGroup = null): array
    {
        $group = $postingGroup ?? (string) Str::uuid();
        $reversal = $this->writeReversal($actor, $line, $postingDate, $group, $transferGroupId, null);

        return [$reversal, ...$this->reverseChildren($actor, $line, $postingDate, $group, $transferGroupId, $reversal->id)];
    }

    /**
     * @return list<int>
     */
    public function collectAffectedFolioIds(FolioLine $root): array
    {
        $ids = [$root->folio_id => true];
        $queue = [$root->id];

        while ($queue !== []) {
            $children = FolioLine::query()
                ->where('property_id', $root->property_id)
                ->whereIn('parent_line_id', $queue)
                ->get(['id', 'folio_id']);

            $queue = [];

            foreach ($children as $child) {
                $ids[$child->folio_id] = true;
                $queue[] = $child->id;
            }
        }

        $list = array_keys($ids);
        sort($list);

        return $list;
    }

    /**
     * @return list<FolioLine>
     */
    private function reverseChildren(
        ?User $actor,
        FolioLine $line,
        string $postingDate,
        string $postingGroup,
        ?string $transferGroupId,
        int $parentReversalId,
    ): array {
        $lines = [];

        foreach ($line->children()->orderBy('id')->get() as $child) {
            if ($child->reversal()->exists()) {
                $lines = [...$lines, ...$this->reverseChildren($actor, $child, $postingDate, $postingGroup, $transferGroupId, $parentReversalId)];

                continue;
            }

            $reversal = $this->writeReversal($actor, $child, $postingDate, $postingGroup, $transferGroupId, $parentReversalId);
            $lines = [...$lines, $reversal, ...$this->reverseChildren($actor, $child, $postingDate, $postingGroup, $transferGroupId, $reversal->id)];
        }

        return $lines;
    }

    private function writeReversal(
        ?User $actor,
        FolioLine $line,
        string $postingDate,
        string $postingGroup,
        ?string $transferGroupId,
        ?int $parentReversalId,
    ): FolioLine {
        $reversal = new FolioLine([
            'transaction_code_id' => $line->transaction_code_id,
            'kind' => $line->kind,
            'description' => $line->description,
            'notes' => $line->notes,
            'quantity' => $line->quantity,
            'unit_amount' => (string) BigDecimal::of($line->unit_amount)->negated()->toScale(2),
            'amount' => (string) BigDecimal::of($line->amount)->negated()->toScale(2),
            'source_type' => $line->source_type,
            'source_id' => $line->source_id,
        ]);
        $reversal->property_id = $line->property_id;
        $reversal->folio_id = $line->folio_id;
        $reversal->posting_group = $postingGroup;
        $reversal->posting_date = CarbonImmutable::parse($postingDate);
        $reversal->service_date = $line->service_date;
        $reversal->reversal_of_id = $line->id;
        $reversal->parent_line_id = $parentReversalId;
        $reversal->transfer_group_id = $transferGroupId;
        $reversal->idempotency_key = 'reverse:'.$line->id;
        $reversal->user_id = $actor?->id;
        $reversal->save();

        return $reversal->refresh();
    }
}
