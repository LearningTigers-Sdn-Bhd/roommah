<?php

declare(strict_types=1);

namespace App\Models\NightAudit;

use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\NightAudit\NightAuditStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $night_audit_id
 * @property AuditStep $step
 * @property AuditStepStatus $status
 * @property int $processed_count
 * @property int $failed_count
 * @property int|null $cursor_id
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property string|null $error_message
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read NightAudit $audit
 */
#[Fillable([
    'property_id', 'night_audit_id', 'step', 'status', 'processed_count', 'failed_count',
    'cursor_id', 'started_at', 'finished_at', 'error_message', 'created_at', 'updated_at',
])]
final class NightAuditStep extends Model
{
    /** @use HasFactory<NightAuditStepFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<NightAudit, $this>
     */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(NightAudit::class, 'night_audit_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'night_audit_id' => 'integer',
            'step' => AuditStep::class,
            'status' => AuditStepStatus::class,
            'processed_count' => 'integer',
            'failed_count' => 'integer',
            'cursor_id' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
