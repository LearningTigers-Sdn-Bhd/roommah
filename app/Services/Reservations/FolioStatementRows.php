<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioRowTag;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\UnitNight;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Constructs FolioRowData entries for posted lines and scheduled blocks, including collected-tax parent rows
 * and server-driven action lists.
 */
final class FolioStatementRows
{
    public function __construct(private CollectedTaxRows $collectedTaxRows) {}

    /**
     * @param  EloquentCollection<int, FolioLine>  $lines
     * @param  Collection<int, Payment>  $payments
     * @param  array<string, int>  $sourceUnits
     * @param  Collection<int, FolioLine>  $parentsElsewhere
     * @param  array<string, int>  $parentUnits
     * @param  list<string>  $allowedChargeActions
     * @param  array<int, string>  $unitLabels
     * @param  list<int>  $priceUnitIds
     * @param  array{canRemoveDiscount: bool, canEdit: bool, canRefund: bool, canDownloadReceipt: bool, canPrintVoucher: bool, businessDate: string|null}  $options
     * @return list<FolioRowData>
     */
    public function posted(
        EloquentCollection $lines,
        Collection $payments,
        array $sourceUnits,
        Collection $parentsElsewhere,
        array $parentUnits,
        array $allowedChargeActions,
        array $unitLabels,
        array $priceUnitIds,
        array $options,
    ): array {
        $nightMorph = (new UnitNight)->getMorphClass();
        $reversed = $lines->pluck('reversal_of_id')->filter()->flip();
        $children = $lines->whereNotNull('parent_line_id')->groupBy('parent_line_id');
        $ids = $lines->pluck('id')->flip();
        $byId = $lines->keyBy('id');
        $rows = [];

        $walk = function (FolioLine $line, int $level, ?int $parentUnitId) use (
            &$walk, &$rows, $sourceUnits, $unitLabels, $children, $reversed, $allowedChargeActions,
            $payments, $nightMorph, $priceUnitIds, $options,
        ): void {
            $tags = [];
            $unitId = $line->source_id === null ? $parentUnitId : ($sourceUnits[$line->source_type.':'.$line->source_id] ?? $parentUnitId);

            if ($line->reversal_of_id !== null) {
                $tags[] = FolioRowTag::Reversal;
            }

            if ($reversed->has($line->id)) {
                $tags[] = FolioRowTag::Reversed;
            }

            $live = $tags === [];
            $actions = match (true) {
                $level === 0 && $live && $line->kind === TransactionKind::Charge => $allowedChargeActions,
                $level === 1 && $live && $line->kind === TransactionKind::Adjustment && $options['canRemoveDiscount'] => ['remove_discount'],
                default => [],
            };

            $correctsNight = $level === 0
                && $live
                && $line->kind === TransactionKind::Charge
                && $line->source_type === $nightMorph
                && in_array($unitId, $priceUnitIds, true);

            if ($correctsNight) {
                $actions[] = 'correct_price';
            }

            if ($options['canEdit'] && $level === 0 && $live && $line->kind === TransactionKind::Charge
                && $line->source_type !== $nightMorph && ! str_starts_with($line->idempotency_key, 'night:')
                && ! str_starts_with($line->idempotency_key, 'payment:')
                && ! $children->get($line->id, collect())->contains(
                    static fn (FolioLine $child): bool => $child->kind === TransactionKind::Adjustment && ! $reversed->has($child->id),
                )) {
                $actions[] = 'edit';
            }

            /** @var Payment|null $payment */
            $payment = $payments->get($line->id);
            $refundable = null;

            if ($payment !== null && $payment->refund_of_id !== null) {
                $tags[] = FolioRowTag::Refund;
            } elseif ($payment !== null) {
                $refundedSum = (string) ($payment->getAttribute('refunds_sum_amount') ?? '0');
                $pendingSum = (string) ($payment->getAttribute('pending_refunds_sum_amount') ?? '0');
                $refundable = (string) BigDecimal::of((string) $payment->amount)->minus($refundedSum)->minus($pendingSum)->toScale(2);
                $canTakeBack = $options['canRefund']
                    && $payment->status === PaymentStatus::Completed
                    && BigDecimal::of($refundable)->isPositive();
                $actions = $canTakeBack ? ['refund'] : [];

                if ($canTakeBack
                    && $payment->paymentMethod->type !== PaymentMethodType::Online
                    && $options['businessDate'] !== null
                    && BigDecimal::of($refundable)->isEqualTo((string) $payment->amount)
                    && $line->posting_date->toDateString() === $options['businessDate']) {
                    $actions[] = 'void';
                }
            }

            $purposeLabel = $payment?->purpose->folioRowLabel();
            $description = $purposeLabel === null ? $line->description : $line->description.' · '.$purposeLabel;
            $printable = $options['canPrintVoucher']
                && $line->kind !== TransactionKind::Payment
                && $line->reversal_of_id === null
                && ! $reversed->has($line->id);

            $rows[] = new FolioRowData(
                key: 'line:'.$line->id,
                state: 'posted',
                date: $line->service_date->toDateString(),
                description: $description,
                level: min($level, 2),
                unit: $unitId === null ? null : ($unitLabels[$unitId] ?? null),
                amount: (string) $line->amount,
                tags: array_map(static fn (FolioRowTag $tag): array => ['value' => $tag->value, 'label' => $tag->label(), 'tone' => $tag->tone()], $tags),
                lineId: $line->id,
                actions: $actions,
                reference: $payment?->reference,
                paymentId: $payment?->id,
                refundable: $refundable,
                canDownloadReceipt: $options['canDownloadReceipt'] && $payment !== null && $payment->refund_of_id === null && $payment->receipt_number !== null,
                kind: $line->kind->value,
                printable: $printable,
                priceUnitId: $correctsNight ? $unitId : null,
                priceNightId: $correctsNight ? $line->source_id : null,
                postedDate: $line->service_date->lt($line->posting_date) ? $line->posting_date->toDateString() : null,
                methodType: $payment?->paymentMethod->type->value,
                receivedOn: $payment !== null && ! $payment->received_on->isSameDay($line->posting_date) ? $payment->received_on->toDateString() : null,
                notes: $payment !== null ? ($payment->notes ?? $line->notes) : $line->notes,
            );

            foreach ($children->get($line->id, []) as $child) {
                /** @var FolioLine $child */
                $walk($child, $level + 1, $unitId);
            }
        };

        $apartParentOf = static function (FolioLine $line) use ($ids, $parentsElsewhere, $byId): ?int {
            $child = $line->parent_line_id === null && $line->reversal_of_id !== null ? $byId->get($line->reversal_of_id) : $line;
            $parentId = $child?->parent_line_id;

            return $parentId !== null && ! $ids->has($parentId) && $parentsElsewhere->has($parentId) ? $parentId : null;
        };

        $apart = $lines->groupBy(static fn (FolioLine $line): int => $apartParentOf($line) ?? 0);
        $shownParents = [];

        foreach ($lines as $line) {
            /** @var FolioLine $line */
            $parentId = $apartParentOf($line);

            if ($parentId === null) {
                if ($line->parent_line_id === null || ! $ids->has($line->parent_line_id)) {
                    $walk($line, 0, null);
                }

                continue;
            }

            if (isset($shownParents[$parentId])) {
                continue;
            }

            $shownParents[$parentId] = true;
            /** @var FolioLine $parent */
            $parent = $parentsElsewhere->get($parentId);
            $parentUnitId = $parent->source_id === null ? null : ($parentUnits[$parent->source_type.':'.$parent->source_id] ?? null);
            $rows[] = $this->collectedTaxRows->parentRow(
                'parent:'.$parent->id,
                'posted',
                $parent->service_date->toDateString(),
                $parent->description,
                $parentUnitId === null ? null : ($unitLabels[$parentUnitId] ?? null),
                $parent->kind->value,
                $parent->folio,
            );

            foreach ($apart->get($parentId, []) as $member) {
                /** @var FolioLine $member */
                $walk($member, 1, $parentUnitId);
                $lastIndex = count($rows) - 1;

                if (in_array('move', $allowedChargeActions, true)
                    && $rows[$lastIndex]->key === 'line:'.$member->id
                    && $member->kind === TransactionKind::Tax
                    && $rows[$lastIndex]->tags === []
                    && $parent->folio->status === FolioStatus::Open) {
                    $rows[$lastIndex]->actions = ['move'];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{target: int|null, unit: int, date: string, rows: list<FolioRowData>, guestTax?: true, parentRow?: FolioRowData, parentTarget?: int|null}>  $blocks
     * @param  Collection<int, Folio>  $foliosById
     * @return list<FolioRowData>
     */
    public function scheduled(
        array $blocks,
        ?Folio $folio,
        ?int $unitId,
        Collection $foliosById,
        bool $canPrintVoucher,
    ): array {
        $rows = [];

        foreach ($blocks as $block) {
            $matches = $folio === null
                ? ($block['target'] === null && $block['unit'] === $unitId)
                : ($block['target'] === $folio->id);

            if (! $matches) {
                continue;
            }

            if (isset($block['parentRow'], $block['parentTarget'])) {
                $parentFolio = $foliosById->get($block['parentTarget']);

                if ($parentFolio instanceof Folio) {
                    $parent = $block['parentRow'];
                    $rows[] = $this->collectedTaxRows->parentRow(
                        'parent:'.$parent->key,
                        'scheduled',
                        $parent->date,
                        $parent->description,
                        $parent->unit,
                        $parent->kind,
                        $parentFolio,
                    );
                }
            }

            foreach ($block['rows'] as $row) {
                $cloned = clone $row;
                $cloned->printable = $canPrintVoucher;
                $rows[] = $cloned;
            }
        }

        return $rows;
    }
}
