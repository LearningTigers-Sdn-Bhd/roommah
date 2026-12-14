<?php

declare(strict_types=1);

namespace App\Data\Events;

use App\Enums\Events\EventStatus;
use App\Models\Events\Event;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The event page header and the Edit event form. The `can*` flags combine the status with the user's `events.manage`. */
#[TypeScript]
final class EventData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $name,
        public string $payerName,
        public ?string $payerPhone,
        public ?int $payerGuestId,
        public ?int $payerCompanyId,
        public string $startsOn,
        public string $endsOn,
        public ?string $notes,
        public string $status,
        public string $statusLabel,
        public bool $canEdit,
        public bool $canConfirm,
        public bool $canCancel,
    ) {}

    /** Expects `payerGuest` and `payerCompany` to be loaded. */
    public static function fromModel(Event $event, bool $canManage): self
    {
        $live = in_array($event->status, [EventStatus::Tentative, EventStatus::Confirmed], true);

        return new self(
            id: $event->id,
            number: $event->number,
            name: $event->name,
            payerName: $event->payerGuest->full_name ?? $event->payerCompany->name ?? '',
            payerPhone: $event->payerGuest->phone ?? $event->payerCompany?->contact_phone,
            payerGuestId: $event->payer_guest_id,
            payerCompanyId: $event->payer_company_id,
            startsOn: $event->starts_on->toDateString(),
            endsOn: $event->ends_on->toDateString(),
            notes: $event->notes,
            status: $event->status->value,
            statusLabel: $event->status->label(),
            canEdit: $canManage && $live,
            canConfirm: $canManage && $event->status === EventStatus::Tentative,
            canCancel: $canManage && $event->status->canTransitionTo(EventStatus::Cancelled),
        );
    }
}
