<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Models\Catalogues\ChargeItem;
use App\Models\Folio\FolioLine;
use App\Models\Property\PropertyAgeGroup;
use App\Services\Folio\Contracts\BillableAddOn;
use Carbon\CarbonImmutable;
use Database\Factories\Reservations\UnitAddOnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An extra sold with a reservation unit. Posted add-ons carry a folio_line_id.
 *
 * @property int $id
 * @property int $reservation_unit_id
 * @property int $charge_item_id
 * @property int $quantity
 * @property string $unit_amount
 * @property CarbonImmutable|null $service_date
 * @property int|null $property_age_group_id
 * @property int|null $folio_line_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['charge_item_id', 'quantity', 'unit_amount', 'service_date', 'property_age_group_id'])]
final class UnitAddOn extends Model implements BillableAddOn
{
    /** @use HasFactory<UnitAddOnFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_amount' => 'decimal:2',
            'service_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }

    /**
     * @return BelongsTo<PropertyAgeGroup, $this>
     */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(PropertyAgeGroup::class, 'property_age_group_id');
    }

    /**
     * @return BelongsTo<FolioLine, $this>
     */
    public function folioLine(): BelongsTo
    {
        return $this->belongsTo(FolioLine::class);
    }

    public function addOnId(): int
    {
        return $this->id;
    }

    public function addOnChargeItemId(): int
    {
        return $this->charge_item_id;
    }

    public function addOnQuantity(): int
    {
        return $this->quantity;
    }

    public function addOnUnitAmount(): string
    {
        return $this->unit_amount;
    }

    public function addOnServiceDate(): ?CarbonImmutable
    {
        return $this->service_date;
    }

    public function addOnFolioLineId(): ?int
    {
        return $this->folio_line_id;
    }

    public function addOnDescription(): string
    {
        $this->loadMissing(['chargeItem', 'ageGroup']);

        return $this->ageGroup !== null
            ? $this->chargeItem->name.' · '.$this->ageGroup->label
            : $this->chargeItem->name;
    }

    public function markPostedToLine(int $folioLineId): void
    {
        $this->folio_line_id = $folioLineId;
        $this->save();
    }

    public function asModel(): Model
    {
        return $this;
    }
}
