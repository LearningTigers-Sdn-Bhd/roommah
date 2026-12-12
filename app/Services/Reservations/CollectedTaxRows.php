<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\CollectedTaxNoteData;
use App\Data\Folio\FolioOptionData;
use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioRowTag;
use App\Enums\Folio\FolioType;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use Illuminate\Support\Collection;

/**
 * Builds muted parent rows and explanatory notes for guest-paid collected taxes whose parent room charge
 * resides on another folio (e.g., Master or Third-party company folio).
 */
final class CollectedTaxRows
{
    /**
     * @param  Collection<int, FolioLine>  $lines
     * @return Collection<int, FolioLine>
     */
    public function parentsElsewhere(int $propertyId, Collection $lines): Collection
    {
        $ids = $lines->pluck('id')->flip();
        $parentIds = $lines
            ->filter(static fn (FolioLine $line): bool => $line->parent_line_id !== null && ! $ids->has($line->parent_line_id))
            ->pluck('parent_line_id')
            ->unique()
            ->values()
            ->all();

        if ($parentIds === []) {
            return collect();
        }

        return FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('id', $parentIds)
            ->with(['folio.payerCompany:id,name', 'folio.payerGuest:id,full_name'])
            ->get()
            ->keyBy('id');
    }

    public function parentRow(
        string $key,
        string $state,
        string $date,
        string $description,
        ?string $unit,
        ?string $kind,
        Folio $folio,
    ): FolioRowData {
        return new FolioRowData(
            key: $key,
            state: $state,
            date: $date,
            description: $description,
            level: 0,
            unit: $unit,
            amount: '0.00',
            tags: [],
            kind: $kind,
            onFolio: new FolioOptionData($folio->id, $this->folioName($folio)),
        );
    }

    /**
     * @param  list<FolioRowData>  $rows
     * @param  Collection<int, Folio>  $folios
     */
    public function note(array $rows, Collection $folios): ?CollectedTaxNoteData
    {
        $company = null;
        $companyFolio = null;
        $taxes = [];
        $under = null;
        $moveLineIds = [];

        foreach ($rows as $row) {
            if ($row->onFolio !== null) {
                $payer = $folios->get($row->onFolio->id)?->payerCompany;

                if ($company === null && $payer !== null) {
                    $company = $payer;
                    $companyFolio = $row->onFolio;
                }

                $under = $row->onFolio->id;

                continue;
            }

            if ($row->level === 0) {
                $under = null;
            } elseif ($under !== null && $row->kind === TransactionKind::Tax->value && ! $this->isCorrection($row)) {
                $taxes[$row->description] = true;

                if ($under === $companyFolio?->id && $row->lineId !== null && in_array('move', $row->actions, true)) {
                    $moveLineIds[] = $row->lineId;
                }
            }
        }

        if ($company === null || $taxes === []) {
            return null;
        }

        return new CollectedTaxNoteData(
            payer: $company->name,
            taxes: array_keys($taxes),
            companyId: $company->id,
            moveLineIds: $moveLineIds,
            moveToFolioId: $moveLineIds === [] ? null : $companyFolio->id,
            moveTo: $moveLineIds === [] ? null : $companyFolio->label,
        );
    }

    private function isCorrection(FolioRowData $row): bool
    {
        foreach ($row->tags as $tag) {
            if (in_array($tag['value'], [FolioRowTag::Reversal->value, FolioRowTag::Reversed->value], true)) {
                return true;
            }
        }

        return false;
    }

    private function folioName(Folio $folio): string
    {
        return match ($folio->type) {
            FolioType::Master => __('Master'),
            FolioType::ThirdParty => $folio->payerCompany->name ?? $folio->payerGuest->full_name ?? __('Third party'),
            FolioType::Unit => __('Unit folio'),
        };
    }
}
