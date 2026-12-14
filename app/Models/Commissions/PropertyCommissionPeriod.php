<?php

declare(strict_types=1);

namespace App\Models\Commissions;

use App\Enums\Commissions\CommissionService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property CommissionService $service
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property-read User|null $creator
 */
#[Fillable(['property_id', 'service', 'starts_on', 'ends_on', 'created_by'])]
final class PropertyCommissionPeriod extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['service' => CommissionService::class, 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
