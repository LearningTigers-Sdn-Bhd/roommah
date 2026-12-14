<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostFolioCharge;
use App\Actions\Folio\PostingResult;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Reservations\UnitNationality;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Posts a policy fee (cancellation, no-show, early departure, late check-out) and its tax children.
 * Uses property-scoped sequential idempotency keys `{$keyPrefix}:{$unit->id}:{$n}`.
 */
final class PostUnitPolicyFee
{
    public function __construct(
        private FolioRouter $folioRouter,
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private TaxCalculator $taxCalculator,
        private UnitNationality $unitNationality,
        private OpenBusinessDate $dates,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        RoomRevenuePolicy $policy,
        Money $fee,
        string $description,
        string $keyPrefix,
        string $postingDate,
        ?AuditingDate $audit = null,
    ): PostingResult {
        return DB::transaction(function () use ($actor, $unit, $policy, $fee, $description, $keyPrefix, $postingDate, $audit): PostingResult {
            if ($policy->property_id !== $unit->property_id) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_TRANSACTION_CODE);
            }

            if ($this->dates->lockForProperty($unit->property_id, $audit)?->toDateString() !== $postingDate) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            return $this->post($actor, $unit, $policy, $fee, $description, $keyPrefix, $postingDate, $audit);
        });
    }

    private function post(
        ?User $actor,
        ReservationUnit $unit,
        RoomRevenuePolicy $policy,
        Money $fee,
        string $description,
        string $keyPrefix,
        string $postingDate,
        ?AuditingDate $audit,
    ): PostingResult {
        $property = $unit->property()->with('settings')->firstOrFail();
        $code = $this->feeCode($policy);

        if ($code === null || $code->kind !== TransactionKind::Charge) {
            return PostingResult::refused(PostingResult::REFUSAL_MISSING_TRANSACTION_CODE);
        }

        $folio = $this->folioRouter->targetFor($unit, $code);

        if ($folio !== null) {
            $folio = Folio::query()->where('property_id', $property->id)->lockForUpdate()->find($folio->id);

            if ($folio === null || $folio->status !== FolioStatus::Open) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }
        }

        $tax = $this->taxCalculator->calculate($property, $code, $fee, '1', $this->unitNationality->for($unit));

        if (! $tax->isCalculated()) {
            return PostingResult::refused((string) ($tax->refusalReason ?? 'tax_unavailable'));
        }

        $folio ??= ($this->createFolio)($unit->reservation, $unit);

        return PostingResult::posted(($this->postFolioCharge)(
            $actor,
            $folio,
            $code,
            $description,
            1,
            $fee,
            $tax,
            $this->nextKey($unit, $keyPrefix),
            $postingDate,
            $unit,
            audit: $audit,
        ));
    }

    private function feeCode(RoomRevenuePolicy $policy): ?TransactionCode
    {
        return TransactionCode::query()
            ->where('property_id', $policy->property_id)
            ->where('system_key', $policy->code->value)
            ->where('active', true)
            ->first();
    }

    private function nextKey(ReservationUnit $unit, string $keyPrefix): string
    {
        $count = FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->where('idempotency_key', 'like', $keyPrefix.':'.$unit->id.':%')
            ->whereNull('parent_line_id')
            ->count();

        return $keyPrefix.':'.$unit->id.':'.($count + 1);
    }
}
