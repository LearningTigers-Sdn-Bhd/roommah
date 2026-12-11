<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TaxData extends Data
{
    /**
     * @param  list<string>  $applies_to
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $code,
        public TaxRateType $rate_type,
        public string $rate,
        public ?string $bed_rate,
        public bool $is_inclusive,
        public bool $foreign_guests_only,
        public bool $collect_at_check_in,
        public bool $can_be_waived,
        public ?string $registration_number,
        public bool $enabled,
        public string $posting_code,
        public array $applies_to,
    ) {}

    public static function fromTax(Tax $tax): self
    {
        return new self(
            id: $tax->id,
            name: $tax->name,
            code: $tax->code,
            rate_type: $tax->rate_type,
            rate: $tax->rate,
            bed_rate: $tax->bed_rate,
            is_inclusive: $tax->is_inclusive,
            foreign_guests_only: $tax->foreign_guests_only,
            collect_at_check_in: $tax->collect_at_check_in,
            can_be_waived: $tax->can_be_waived,
            registration_number: $tax->registration_number,
            enabled: $tax->enabled,
            posting_code: $tax->transactionCode->code,
            applies_to: self::appliesTo($tax),
        );
    }

    /**
     * Room revenue appears once for all five room codes, then each charge item once.
     *
     * @return list<string>
     */
    private static function appliesTo(Tax $tax): array
    {
        $codes = $tax->applicableTransactionCodes;
        $roomRevenue = $codes->contains(
            fn (TransactionCode $code): bool => in_array($code->system_key, SystemTransactionCode::roomRevenueKeys(), true),
        );
        $otherNames = array_values($codes
            ->reject(fn (TransactionCode $code): bool => in_array($code->system_key, SystemTransactionCode::roomRevenueKeys(), true))
            ->map(fn (TransactionCode $code): string => $code->chargeItem->name ?? $code->name)
            ->sort()
            ->all());

        return $roomRevenue ? [(string) __('Room revenue'), ...$otherNames] : $otherNames;
    }
}
