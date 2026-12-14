<?php

declare(strict_types=1);

namespace App\Models\Reports;

use App\Enums\Reports\PageOrientation;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Reports\ReportLayoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The saved column layout of one report of one property, shared by every user so a printed report looks the same
 * whoever prints it. No row means the code defaults apply.
 *
 * @property int $id
 * @property int $property_id
 * @property string $report_key
 * @property PageOrientation $orientation
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read Collection<int, ReportLayoutColumn> $columns
 */
#[Fillable(['property_id', 'report_key', 'orientation'])]
final class ReportLayout extends Model
{
    /** @use HasFactory<ReportLayoutFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'orientation' => PageOrientation::class,
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<ReportLayoutColumn, $this>
     */
    public function columns(): HasMany
    {
        return $this->hasMany(ReportLayoutColumn::class)->orderBy('position');
    }
}
