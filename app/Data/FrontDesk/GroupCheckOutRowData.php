<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Read-only preview row for a unit on the group check-out page.
 */
final readonly class GroupCheckOutRowData
{
    /**
     * @param  list<string>  $choices
     * @param  list<string>  $incomingScheduled
     * @param  list<UnitPendingLineData>  $pendingLines
     */
    public function __construct(
        public int $unitId,
        public string $label,
        public ?string $guestName,
        public string $status,
        public string $group,
        public string $kind,
        public bool $ticked,
        public bool $selectable,
        public ?string $note,
        public string $departureDate,
        public ?string $checkedOutDate,
        public string $balance,
        public string $collectAmount,
        public string $refundAmount,
        public string $moveAmount,
        public string $refundOnMove,
        public array $choices,
        public ?string $defaultChoice,
        public ?int $defaultMethodId,
        public array $incomingScheduled,
        public bool $folioClosed,
        public ?int $closedFolioId,
        public bool $canReopenFolio,
        public bool $canMoveScheduled,
        public array $pendingLines,
        public string $pendingTotal,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'unit_id' => $this->unitId,
            'label' => $this->label,
            'guest_name' => $this->guestName,
            'status' => $this->status,
            'group' => $this->group,
            'kind' => $this->kind,
            'ticked' => $this->ticked,
            'selectable' => $this->selectable,
            'note' => $this->note,
            'departure_date' => $this->departureDate,
            'checked_out_date' => $this->checkedOutDate,
            'balance' => $this->balance,
            'collect_amount' => $this->collectAmount,
            'refund_amount' => $this->refundAmount,
            'move_amount' => $this->moveAmount,
            'refund_on_move' => $this->refundOnMove,
            'choices' => $this->choices,
            'default_choice' => $this->defaultChoice,
            'default_method_id' => $this->defaultMethodId,
            'incoming_scheduled' => $this->incomingScheduled,
            'folio_closed' => $this->folioClosed,
            'closed_folio_id' => $this->closedFolioId,
            'can_reopen_folio' => $this->canReopenFolio,
            'can_move_scheduled' => $this->canMoveScheduled,
            'pending_lines' => array_map(static fn (UnitPendingLineData $line): array => $line->toArray(), $this->pendingLines),
            'pending_total' => $this->pendingTotal,
        ];
    }
}
