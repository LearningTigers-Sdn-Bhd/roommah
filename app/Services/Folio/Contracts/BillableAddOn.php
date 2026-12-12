<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Contract implemented by UnitAddOn for Folio posting.
 */
interface BillableAddOn
{
    public function addOnId(): int;

    public function addOnChargeItemId(): int;

    public function addOnQuantity(): int;

    public function addOnUnitAmount(): string;

    public function addOnServiceDate(): ?CarbonImmutable;

    public function addOnFolioLineId(): ?int;

    public function addOnDescription(): string;

    public function markPostedToLine(int $folioLineId): void;

    public function asModel(): Model;
}
