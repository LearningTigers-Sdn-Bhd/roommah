<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Models\Reservations\ReservationView;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationViewData extends Data
{
    public function __construct(
        public string $key,
        public ?int $id,
        public ?string $builtinKey,
        public string $name,
        public string $icon,
        public int $position,
        public bool $isHidden,
        public string $rule,
        public ?int $dateOffsetDays,
        public ?int $dateSpanDays,
        public bool $showsEveryone,
        public string $sort,
        public ?string $status,
        public ?int $bookingSourceId,
        public ?int $companyId,
        public ?int $salesPersonId,
        public ?int $marketSegmentId,
        public ?string $remarkKind,
        public int $count,
    ) {}

    public static function fromModel(ReservationView $view, int $count): self
    {
        return new self(
            key: $view->key(),
            id: $view->exists ? $view->id : null,
            builtinKey: $view->builtin_key?->value,
            name: $view->name,
            icon: $view->icon,
            position: $view->position,
            isHidden: $view->is_hidden,
            rule: $view->rule->value,
            dateOffsetDays: $view->date_offset_days,
            dateSpanDays: $view->date_span_days,
            showsEveryone: $view->shows_everyone,
            sort: $view->sort,
            status: $view->status?->value,
            bookingSourceId: $view->booking_source_id,
            companyId: $view->company_id,
            salesPersonId: $view->sales_person_id,
            marketSegmentId: $view->market_segment_id,
            remarkKind: $view->remark_kind?->value,
            count: $count,
        );
    }
}
