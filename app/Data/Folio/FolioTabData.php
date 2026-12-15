<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FolioTabData extends Data
{
    /**
     * @param  list<FolioRailItemData>  $folios
     * @param  array{room_total: string, charged: string, scheduled_total: string, projected_total: string, paid: string, billed: string, balance: string, projected_balance: string, projection_incomplete: bool, projection_problems: list<array{code: string, message: string, unit_id: int|null, source_key: string|null}>}  $money
     * @param  list<array{id: int, name: string, default_amount: string|null, allow_override: bool}>  $chargeItems
     * @param  list<array{id: int, name: string, type: string, value: string|null, scope: string, allow_override: bool}>  $discounts
     * @param  list<array{id: int, name: string, type: string, requires_reference: bool}>  $paymentMethods
     * @param  list<array{value: string, label: string}>  $paymentPurposes
     */
    public function __construct(
        public int $reservationId,
        public string $reservationReference,
        public string $currency,
        public array $folios,
        public ?FolioData $folio,
        public array $money,
        public array $chargeItems,
        public array $discounts,
        public bool $canManageRouting,
        public array $paymentMethods = [],
        public array $paymentPurposes = [],
    ) {}
}
