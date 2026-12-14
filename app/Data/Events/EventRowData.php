<?php

declare(strict_types=1);

namespace App\Data\Events;

use App\Models\Events\Event;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One row of the Events list. `balance` is the event folio's balance, calculated from its lines. */
#[TypeScript]
final class EventRowData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $name,
        public string $payerName,
        public string $startsOn,
        public string $endsOn,
        public string $status,
        public string $statusLabel,
        public string $balance,
    ) {}

    /** Expects `payerGuest` and `payerCompany` to be loaded. */
    public static function fromModel(Event $event, string $balance): self
    {
        return new self(
            id: $event->id,
            number: $event->number,
            name: $event->name,
            payerName: $event->payerGuest->full_name ?? $event->payerCompany->name ?? '',
            startsOn: $event->starts_on->toDateString(),
            endsOn: $event->ends_on->toDateString(),
            status: $event->status->value,
            statusLabel: $event->status->label(),
            balance: $balance,
        );
    }
}
