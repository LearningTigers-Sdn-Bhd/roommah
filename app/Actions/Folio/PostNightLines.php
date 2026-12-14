<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Folio\CollectedTaxPayer;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\Contracts\BillableNight;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\NightQuote;
use App\Services\Folio\QuotedCharge;
use App\Services\Folio\QuotedDiscount;
use Illuminate\Support\Str;

/**
 * Writes the lines of a validated NightQuote onto their routed folios inside an open transaction.
 */
final class PostNightLines
{
    public function __construct(
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private CollectedTaxPayer $collectedTaxPayer,
        private FolioRouter $folioRouter,
    ) {}

    /**
     * @param  array<string, Folio|null>  $targets
     * @return list<FolioLine>
     */
    public function __invoke(
        ?User $actor,
        BillableUnit $unit,
        BillableNight $night,
        NightQuote $quote,
        array $targets,
        string $postingDate,
        ?int $stayDiscountCodeId,
        ?string $roomDescription = null,
        ?AuditingDate $audit = null,
    ): array {
        $unitFolio = null;
        $postingGroup = (string) Str::uuid();
        $result = [];

        foreach ($quote->charges as $index => $charge) {
            $folio = $targets[$charge->key] ?? $unitFolio ??= ($this->createFolio)($unit->unitReservation(), $unit);
            $splitTaxIds = $index === 0 ? $this->splitTaxIds($unit, $folio, $charge) : [];
            $taxFolios = [];

            if ($splitTaxIds !== []) {
                $unitFolio = $this->lockGuestFolio($unit);
                $taxFolios = array_fill_keys($splitTaxIds, $unitFolio);
            }

            array_push($result, ...($this->postFolioCharge)(
                actor: $actor,
                folio: $folio,
                code: $charge->code,
                description: $index === 0 && $roomDescription !== null ? $roomDescription : $charge->description,
                quantity: 1,
                unitAmount: $charge->unitAmount,
                tax: $charge->tax,
                key: $charge->key,
                postingDate: $postingDate,
                source: $night->asModel(),
                lineAmount: $charge->lineAmount,
                discounts: $this->discounts($charge, $stayDiscountCodeId),
                serviceDate: $night->nightDate()->toDateString(),
                taxFolios: $taxFolios,
                postingGroup: $postingGroup,
                audit: $audit,
            ));
        }

        return $result;
    }

    /** @return list<QuotedDiscount> */
    private function discounts(QuotedCharge $charge, ?int $stayDiscountCodeId): array
    {
        return array_map(
            static fn (QuotedDiscount $discount): QuotedDiscount => new QuotedDiscount(
                key: $discount->key,
                transactionCodeId: $discount->transactionCodeId ?? $stayDiscountCodeId,
                description: $discount->description,
                amount: $discount->amount,
            ),
            $charge->discounts,
        );
    }

    /** @return array<int, int> */
    private function splitTaxIds(BillableUnit $unit, Folio $folio, QuotedCharge $charge): array
    {
        $guestTaxIds = $this->collectedTaxPayer->guestTaxIds($unit, $folio);
        $chargedTaxIds = array_map(static fn ($tax): int => $tax->taxId, $charge->tax->taxes);

        return array_intersect($chargedTaxIds, $guestTaxIds);
    }

    private function lockGuestFolio(BillableUnit $unit): Folio
    {
        $folio = $this->folioRouter->unitFolio($unit);

        if ($folio === null) {
            return ($this->createFolio)($unit->unitReservation(), $unit);
        }

        $locked = Folio::query()->where('property_id', $unit->unitPropertyId())->lockForUpdate()->findOrFail($folio->id);

        if ($locked->status !== FolioStatus::Open) {
            throw ActionRefused::because(
                'The guest folio is closed. Reopen it before posting room charges.',
                PostingResult::REFUSAL_FOLIO_NOT_OPEN,
            );
        }

        return $locked;
    }
}
