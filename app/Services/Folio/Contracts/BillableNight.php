<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Contract implemented by UnitNight so Folio (Level 5) can quote and post nightly room charges.
 */
interface BillableNight
{
    public function nightId(): int;

    public function nightDate(): CarbonImmutable;

    public function nightRatePlanId(): int;

    public function nightRatePlanName(): string;

    public function nightBaseAmount(): string;

    public function nightExtraAmount(): string;

    public function nightSupplementAmount(): string;

    public function nightDiscountAmount(): string;

    public function nightOverrideAmount(): ?string;

    public function asModel(): Model;
}
