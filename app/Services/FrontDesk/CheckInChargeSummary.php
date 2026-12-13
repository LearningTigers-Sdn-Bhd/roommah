<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioType;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use Brick\Math\BigDecimal;

/**
 * Summarizes scheduled folio blocks into per-code check-in collection rows (Room + other transaction codes).
 */
final class CheckInChargeSummary
{
    /**
     * @param  list<array{target: int|null, unit: int, date: string, code: TransactionCode, follows?: TransactionCode|null, rows: list<FolioRowData>, guestTax?: true}>  $blocks
     * @return list<array{codeId: int, name: string, count: int, perNight: bool, label: string, amount: string, isStay: bool, holdsTaxes: bool, folio: string, chargedTo: string|null, payable: bool}>
     */
    public function summarize(int $propertyId, array $blocks, ?int $unitFolioId): array
    {
        $stayKeys = [SystemTransactionCode::RoomRevenue->value, SystemTransactionCode::DayUseRevenue->value];
        $targetIds = array_values(array_unique(array_filter(array_column($blocks, 'target'))));
        $folios = $targetIds === []
            ? collect()
            : Folio::query()
                ->where('property_id', $propertyId)
                ->with('payerCompany')
                ->whereIn('id', $targetIds)
                ->get()
                ->keyBy('id');

        $splitTaxes = array_any($blocks, static fn (array $block): bool => $block['guestTax'] ?? false);
        $entries = [];

        foreach ($blocks as $block) {
            if ($block['guestTax'] ?? false) {
                continue;
            }

            $code = $block['code'];
            $isStay = in_array($code->system_key, $stayKeys, true)
                || in_array(($block['follows'] ?? null)?->system_key, $stayKeys, true);
            $key = $isStay ? 'stay' : 'code:'.$code->id;
            $entry = $entries[$key] ?? [
                'code' => $code,
                'isStay' => $isStay,
                'count' => 0,
                'amount' => BigDecimal::zero(),
                'target' => $block['target'],
            ];

            if ($isStay && in_array($code->system_key, $stayKeys, true)) {
                $entry['code'] = $code;
                $entry['count']++;
            } elseif (! $isStay) {
                $entry['count']++;
            }

            foreach ($block['rows'] as $row) {
                $entry['amount'] = $entry['amount']->plus($row->amount);
            }

            $entries[$key] = $entry;
        }

        uksort($entries, static fn (string $a, string $b): int => ($a === 'stay' ? 0 : 1) <=> ($b === 'stay' ? 0 : 1));

        return array_values(array_filter(array_map(static function (array $entry) use ($folios, $unitFolioId, $splitTaxes): array {
            /** @var TransactionCode $code */
            $code = $entry['code'];
            /** @var Folio|null $folio */
            $folio = $entry['target'] === null || $entry['target'] === $unitFolioId ? null : $folios->get($entry['target']);
            $place = match (true) {
                $folio === null => 'unit',
                $folio->type === FolioType::Master => 'master',
                default => 'other',
            };
            $company = $folio?->payerCompany;

            return [
                'codeId' => $code->id,
                'name' => $code->name,
                'count' => $entry['count'],
                'perNight' => $code->system_key === SystemTransactionCode::RoomRevenue->value,
                'label' => match (true) {
                    $code->system_key === SystemTransactionCode::RoomRevenue->value => trans_choice('Room · :count night|Room · :count nights', $entry['count']),
                    $code->system_key === SystemTransactionCode::DayUseRevenue->value => (string) __('Day use'),
                    $entry['count'] > 1 => (string) __(':name · :count×', ['name' => $code->name, 'count' => $entry['count']]),
                    default => $code->name,
                },
                'amount' => (string) $entry['amount']->toScale(2),
                'isStay' => $entry['isStay'],
                'holdsTaxes' => $entry['isStay'] && ! $splitTaxes,
                'folio' => $place,
                'chargedTo' => match (true) {
                    $place === 'unit' => null,
                    $company !== null => (string) __('Billed to :company', ['company' => $company->name]),
                    $place === 'master' => (string) __('On the master folio'),
                    default => (string) __('On another folio'),
                },
                'payable' => $place === 'unit' || ($place === 'master' && $company === null),
            ];
        }, $entries), static fn (array $charge): bool => BigDecimal::of($charge['amount'])->isPositive()));
    }
}
