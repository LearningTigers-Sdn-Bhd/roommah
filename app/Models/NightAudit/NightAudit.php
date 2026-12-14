<?php

declare(strict_types=1);

namespace App\Models\NightAudit;

use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\NightAudit\NightAuditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $property_id
 * @property int $business_date_id
 * @property AuditTrigger $trigger
 * @property AuditStatus $status
 * @property int $attempt
 * @property string $owner_token
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $completed_at
 * @property int|null $run_by
 * @property bool $forced
 * @property string|null $force_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read BusinessDate $businessDate
 * @property-read User|null $runBy
 * @property-read Collection<int, NightAuditStep> $steps
 * @property-read Collection<int, NightAuditException> $exceptions
 */
#[Hidden(['owner_token'])]
#[Fillable([
    'property_id', 'business_date_id', 'trigger', 'status', 'attempt', 'owner_token',
    'started_at', 'completed_at', 'run_by', 'forced', 'force_reason', 'created_at', 'updated_at',
])]
final class NightAudit extends Model
{
    /** @use HasFactory<NightAuditFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<BusinessDate, $this>
     */
    public function businessDate(): BelongsTo
    {
        return $this->belongsTo(BusinessDate::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function runBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }

    /**
     * @return HasMany<NightAuditStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(NightAuditStep::class);
    }

    /**
     * @return HasMany<NightAuditException, $this>
     */
    public function exceptions(): HasMany
    {
        return $this->hasMany(NightAuditException::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'business_date_id' => 'integer',
            'trigger' => AuditTrigger::class,
            'status' => AuditStatus::class,
            'attempt' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'run_by' => 'integer',
            'forced' => 'boolean',
        ];
    }
}
