<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Folio\CollectedTaxPayer;
use App\Services\Folio\Contracts\BillableNight;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\NightQuote;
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
    ): array {
        $unitFolio = null;
        $postingGroup = (string) Str::uuid();
        $result = [];

        foreach ($quote->charges as $index => $charge) {
            $folio = $targets[$charge->key] ?? $unitFolio ??= ($this->createFolio)($unit->unitReservation(), $unit);
            $taxFolios = [];

            foreach ($index === 0 ? $this->collectedTaxPayer->guestTaxIds($unit, $folio) : [] as $taxId) {
                $taxFolios[$taxId] = $unitFolio ??= ($this->folioRouter->unitFolio($unit) ?? ($this->createFolio)($unit->unitReservation(), $unit));
            }

            $discounts = array_map(
                static fn (QuotedDiscount $discount): QuotedDiscount => new QuotedDiscount(
                    key: $discount->key,
                    transactionCodeId: $discount->transactionCodeId ?? $stayDiscountCodeId,
                    description: $discount->description,
                    amount: $discount->amount,
                ),
                $charge->discounts,
            );

            $lines = ($this->postFolioCharge)(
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
                discounts: $discounts,
                serviceDate: $night->nightDate()->toDateString(),
                taxFolios: $taxFolios,
                postingGroup: $postingGroup,
            );

            array_push($result, ...$lines);
        }

        return $result;
    }
}
