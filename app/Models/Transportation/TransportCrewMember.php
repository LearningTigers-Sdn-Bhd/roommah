<?php

declare(strict_types=1);

namespace App\Models\Transportation;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Transportation\TransportCrewMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A skipper, boat crew member or driver. `works_for` names a subcontractor; null is own staff.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $works_for
 * @property bool $active
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'phone', 'works_for', 'active'])]
final class TransportCrewMember extends Model
{
    /** @use HasFactory<TransportCrewMemberFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'transport_crew';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
