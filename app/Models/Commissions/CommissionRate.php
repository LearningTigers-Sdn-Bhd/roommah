<?php

declare(strict_types=1);

namespace App\Models\Commissions;

use App\Enums\Commissions\CommissionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property CommissionService $service
 * @property string $rate
 * @property CarbonImmutable $effective_from
 */
#[Fillable(['service', 'rate', 'effective_from', 'created_by'])]
final class CommissionRate extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['service' => CommissionService::class, 'rate' => 'decimal:2', 'effective_from' => 'immutable_date'];
    }
}
