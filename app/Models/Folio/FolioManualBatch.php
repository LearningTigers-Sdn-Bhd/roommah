<?php

declare(strict_types=1);

namespace App\Models\Folio;

use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Append-only audit header for a manual folio batch entry.
 *
 * @property int $id
 * @property int $property_id
 * @property int $folio_id
 * @property string $reason
 * @property int $user_id
 * @property string $idempotency_key
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['reason', 'idempotency_key'])]
final class FolioManualBatch extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<FolioLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(FolioLine::class, 'manual_batch_id');
    }
}
