<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Undoes one credit-move pair by reversing both lines atomically under locked open business date and folios.
 */
final class UndoCreditMove
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private ReverseLine $reverseLine,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, FolioLine $line): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $line->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $line): PostingResult {
            $propertyId = $line->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $current = FolioLine::query()
                ->where('property_id', $propertyId)
                ->with('transactionCode')
                ->findOrFail($line->id);

            if ($current->transactionCode->system_key !== SystemTransactionCode::FolioTransfer->value || $current->transfer_group_id === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NOT_A_CREDIT_MOVE);
            }

            if ($current->reversal_of_id !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_LINE_IS_REVERSAL);
            }

            $pair = FolioLine::query()
                ->where('property_id', $propertyId)
                ->where('transfer_group_id', $current->transfer_group_id)
                ->where('transaction_code_id', $current->transaction_code_id)
                ->whereNull('reversal_of_id')
                ->orderBy('id')
                ->get();

            if ($pair->count() !== 2) {
                return PostingResult::refused(PostingResult::REFUSAL_NOT_A_CREDIT_MOVE);
            }

            $folioIds = array_values(array_unique($pair->pluck('folio_id')->map(static fn (mixed $id): int => (int) $id)->all()));
            sort($folioIds);

            $folios = Folio::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $folioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (FolioLine::query()->where('property_id', $propertyId)->whereIn('reversal_of_id', $pair->modelKeys())->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_ALREADY_REVERSED);
            }

            if ($folios->contains(static fn (Folio $f): bool => $f->status !== FolioStatus::Open)) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $date = $businessDate->toDateString();
            $postingGroup = (string) Str::uuid();
            $lines = [];

            foreach ($pair as $moved) {
                $lines = [...$lines, ...$this->reverseLine->post($actor, $moved, $date, $current->transfer_group_id, $postingGroup)];
            }

            /** @var Folio $firstFolio */
            $firstFolio = $folios->firstOrFail();

            activity()
                ->performedOn($firstFolio->loadMissing('reservation')->reservation)
                ->causedBy($actor)
                ->event('folio.credit_move_undone')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_line_ids' => $pair->modelKeys(),
                    'posting_group' => $postingGroup,
                    'amount' => (string) $pair->max('amount'),
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio credit move undone');

            return PostingResult::posted($lines);
        });
    }
}
