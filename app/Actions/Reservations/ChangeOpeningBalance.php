<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\PostingResult;
use App\Actions\Folio\ReverseLine;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Corrects a posted opening balance strictly through append-only ledger entries:
 * reverses the live opening line and (when non-zero) appends the replacement line under one posting_group.
 */
final class ChangeOpeningBalance
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FirstBusinessDate $firstBusinessDate,
        private ReverseLine $reverseLine,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, FolioLine $line, string $amount, string $reason): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $line->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if (trim($reason) === '') {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID, 'Provide a reason for changing the opening balance.');
        }

        $normalized = PostOpeningBalance::normalize($amount);

        if ($normalized === null) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        return DB::transaction(function () use ($actor, $line, $normalized, $reason): PostingResult {
            $propertyId = $line->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $current = FolioLine::query()->where('property_id', $propertyId)->findOrFail($line->id);
            $folio = Folio::query()->where('property_id', $propertyId)->with(['property', 'reservation'])->lockForUpdate()->findOrFail($current->folio_id);
            $goLive = $this->firstBusinessDate->date($folio->property);

            if ($goLive === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $code = PostOpeningBalance::code($propertyId);

            if ($code === null || $current->transaction_code_id !== $code->id || $current->reversal_of_id !== null || $current->parent_line_id !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_OPENING_BALANCE_NOT_FOUND);
            }

            if ($current->reversal()->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_ALREADY_REVERSED);
            }

            if ($folio->status !== FolioStatus::Open) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $postingGroup = (string) Str::uuid();
            $postingDate = $businessDate->toDateString();
            $serviceDate = $goLive->lte($businessDate) ? $goLive->toDateString() : $postingDate;

            $reversal = $this->reverseLine->post($actor, $current, $postingDate, null, $postingGroup);
            $lines = [$reversal[0]];

            if (! BigDecimal::of($normalized)->isZero()) {
                $lines[] = PostOpeningBalance::write($actor, $folio, $code, $normalized, $postingDate, $serviceDate, $postingGroup);
            }

            activity()
                ->performedOn($folio->reservation)
                ->causedBy($actor)
                ->event('folio.opening_balance_changed')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'posting_group' => $postingGroup,
                    'old_amount' => $current->amount,
                    'new_amount' => $normalized,
                    'reason' => trim($reason),
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Opening balance changed');

            return PostingResult::posted($lines);
        });
    }
}
