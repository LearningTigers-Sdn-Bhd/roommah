<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves posted charge trees across Open folios of the same reservation by atomic reversal + copy,
 * preserving source, service_date, notes, discounts, and tax relationships. Refuses payment lines.
 */
final class TransferLines
{
    public const int MAX_LINES = 200;

    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private ReverseLine $reverseLine,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<FolioLine>  $lines
     */
    public function __invoke(User $actor, array $lines, Folio $target): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $target->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $ids = array_values(array_unique(array_map(static fn (FolioLine $line): int => $line->id, $lines)));

        if ($ids === []) {
            return PostingResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
        }

        if (count($ids) > self::MAX_LINES) {
            return PostingResult::refused(PostingResult::REFUSAL_TOO_MANY_LINES);
        }

        return DB::transaction(function () use ($actor, $ids, $target): PostingResult {
            $propertyId = $target->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $sources = FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->get();

            $sourceFolioIds = $sources->pluck('folio_id')->unique()->values()->all();

            if ($sources->count() !== count($ids) || in_array($target->id, $sourceFolioIds, true)) {
                return PostingResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
            }

            $childFolioIds = FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('parent_line_id', $ids)
                ->whereNotIn('folio_id', $sourceFolioIds)
                ->distinct()
                ->pluck('folio_id')
                ->all();

            $allFolioIds = array_values(array_unique([...$sourceFolioIds, ...$childFolioIds, $target->id]));
            sort($allFolioIds);

            $folios = Folio::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $allFolioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $targetFolio = $folios->get($target->id);

            if (! $targetFolio instanceof Folio || $folios->count() !== count($allFolioIds)) {
                return PostingResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
            }

            if ($folios->contains(static fn (Folio $f): bool => $f->reservation_id !== $targetFolio->reservation_id)) {
                return PostingResult::refused(PostingResult::REFUSAL_DIFFERENT_RESERVATION);
            }

            if ($folios->contains(static fn (Folio $f): bool => $f->status !== FolioStatus::Open)) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $reversedIds = FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('reversal_of_id', $ids)
                ->pluck('reversal_of_id')
                ->all();

            foreach ($sources as $source) {
                if ($source->parent_line_id !== null || $source->reversal_of_id !== null || in_array($source->id, $reversedIds, true)) {
                    return PostingResult::refused(PostingResult::REFUSAL_LINE_NOT_TRANSFERABLE);
                }
            }

            if ($sources->contains(static fn (FolioLine $line): bool => $line->kind === TransactionKind::Payment)
                || FolioLine::query()->where('property_id', $propertyId)->whereIn('id', $ids)->whereHas('payment')->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_PAYMENT_LINE);
            }

            if (FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $ids)
                ->whereHas('transactionCode', static fn ($q) => $q->where('system_key', SystemTransactionCode::FolioTransfer->value))
                ->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_LINE_NOT_TRANSFERABLE);
            }

            $transferGroup = (string) Str::uuid();
            $postingGroup = (string) Str::uuid();
            $date = $businessDate->toDateString();
            $copies = [];

            foreach ($sources as $source) {
                $parentCopy = $this->copy($actor, $source, $targetFolio, $date, $transferGroup, $postingGroup, null);
                $copies = [...$copies, $parentCopy, ...$this->copyChildren($actor, $source, $targetFolio, $date, $transferGroup, $postingGroup, $parentCopy->id)];
                $this->reverseLine->post($actor, $source, $date, $transferGroup, $postingGroup);
            }

            return PostingResult::posted($copies);
        });
    }

    /**
     * @return list<FolioLine>
     */
    private function copyChildren(
        User $actor,
        FolioLine $line,
        Folio $target,
        string $postingDate,
        string $transferGroup,
        string $postingGroup,
        int $parentCopyId,
    ): array {
        $copies = [];

        foreach ($line->children()->where('property_id', $line->property_id)->orderBy('id')->get() as $child) {
            if ($child->reversal()->exists()) {
                $copies = [...$copies, ...$this->copyChildren($actor, $child, $target, $postingDate, $transferGroup, $postingGroup, $parentCopyId)];

                continue;
            }

            $childTarget = $child->folio_id === $line->folio_id ? $target : $child->loadMissing('folio')->folio;
            $copy = $this->copy($actor, $child, $childTarget, $postingDate, $transferGroup, $postingGroup, $parentCopyId);
            $copies = [...$copies, $copy, ...$this->copyChildren($actor, $child, $target, $postingDate, $transferGroup, $postingGroup, $copy->id)];
        }

        return $copies;
    }

    public function copy(
        User $actor,
        FolioLine $line,
        Folio $target,
        string $postingDate,
        string $transferGroup,
        string $postingGroup,
        ?int $parentCopyId,
    ): FolioLine {
        $copy = new FolioLine([
            'transaction_code_id' => $line->transaction_code_id,
            'kind' => $line->kind,
            'description' => $line->description,
            'notes' => $line->notes,
            'quantity' => $line->quantity,
            'unit_amount' => $line->unit_amount,
            'amount' => $line->amount,
            'source_type' => $line->source_type,
            'source_id' => $line->source_id,
        ]);
        $copy->property_id = $target->property_id;
        $copy->folio_id = $target->id;
        $copy->posting_group = $postingGroup;
        $copy->posting_date = CarbonImmutable::parse($postingDate);
        $copy->service_date = $line->service_date;
        $copy->parent_line_id = $parentCopyId;
        $copy->transfer_group_id = $transferGroup;
        $copy->idempotency_key = 'transfer:'.$transferGroup.':'.$line->id;
        $copy->user_id = $actor->id;
        $copy->save();

        return $copy->refresh();
    }
}
