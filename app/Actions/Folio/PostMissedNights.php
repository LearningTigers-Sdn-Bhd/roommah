<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Exceptions\ActionRefused;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\OpenBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Posts every unposted night and scheduled add-on of a unit in [goLive, businessDate).
 * Runs atomically: if any missed night or add-on refuses, all writes roll back and that refusal is returned.
 */
final class PostMissedNights
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FirstBusinessDate $firstBusinessDate,
        private PostRoomCharges $postRoomCharges,
        private PostScheduledAddOns $postScheduledAddOns,
        private StayLedgerRepository $stays,
    ) {}

    public function __invoke(?User $actor, BillableUnit $unit, ?AuditingDate $audit = null): PostingResult
    {
        try {
            return DB::transaction(function () use ($actor, $unit, $audit): PostingResult {
                $propertyId = $unit->unitPropertyId();
                $locked = $this->stays->lockUnit($propertyId, $unit->unitId());

                if ($locked === null) {
                    return PostingResult::refused(PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
                }

                $property = $locked->unitProperty();

                $businessDate = $this->openBusinessDate->lockForProperty($propertyId, $audit);
                $goLive = $this->firstBusinessDate->date($property);

                if ($businessDate === null || $goLive === null) {
                    return PostingResult::refused(
                        PostingResult::REFUSAL_NO_BUSINESS_DATE,
                        'An open business date is required to post missed nights.',
                    );
                }

                $lines = [];

                foreach ($this->missedNightDates($propertyId, $locked->unitId(), $goLive, $businessDate) as $date) {
                    $result = ($this->postRoomCharges)($actor, $locked, CarbonImmutable::parse($date), $audit);

                    $this->append($lines, $result, 'Missed night refused.');
                }

                foreach ($this->stays->unpostedAddOnIdsInRange($locked->unitId(), $goLive, $businessDate) as $addOnId) {
                    $result = $this->postScheduledAddOns->post($actor, $property, $addOnId, $businessDate, $audit);

                    $this->append($lines, $result, 'Missed add-on refused.');
                }

                return PostingResult::posted($lines);
            });
        } catch (ActionRefused $refused) {
            return PostingResult::refused($refused->errorCode, $refused->getMessage());
        }
    }

    /** @param list<FolioLine> $lines */
    private function append(array &$lines, PostingResult $result, string $message): void
    {
        if ($result->isRefused()) {
            throw ActionRefused::because($result->message ?? $message, (string) $result->refusal);
        }

        array_push($lines, ...$result->lines);
    }

    /**
     * @return list<string>
     */
    private function missedNightDates(int $propertyId, int $unitId, CarbonImmutable $goLive, CarbonImmutable $businessDate): array
    {
        $nights = $this->stays->nightsInRange($unitId, $goLive, $businessDate);

        if ($nights === []) {
            return [];
        }

        $keys = array_map(static fn (array $night): string => 'night:'.$night['id'], $nights);
        $posted = FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('idempotency_key', $keys)
            ->pluck('idempotency_key')
            ->all();

        $dates = [];

        foreach ($nights as $night) {
            if (! in_array('night:'.$night['id'], $posted, true)) {
                $dates[] = $night['date'];
            }
        }

        return $dates;
    }
}
