<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Actions\Catalogues\CreateChargeItem;
use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityKind;
use App\Models\Catalogues\ChargeItem;
use App\Models\Facilities\Facility;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveFacility
{
    public function __construct(private readonly CreateChargeItem $createChargeItem, private readonly UpdateChargeItem $updateChargeItem) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Property $property, FacilityKind $kind, array $input, ?Facility $existing = null): Facility
    {
        return DB::transaction(function () use ($actor, $property, $kind, $input, $existing): Facility {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $facilities = Facility::query()->where('property_id', $property->id);
            $facility = $existing === null ? new Facility : (clone $facilities)->where('kind', $kind)->with('chargeItem')->lockForUpdate()->findOrFail($existing->id);
            $name = (string) $input['name'];
            $code = (string) $input['code'];
            $item = $facility->exists ? $facility->chargeItem : ($this->createChargeItem)($property, $actor, [
                'name' => $name, 'code' => $code, 'category' => TransactionCategory::Facility,
            ]);
            $active = (bool) ($input['active'] ?? $item->active);
            $this->saveCharge($actor, $item, $input, $active);
            $facility->forceFill($this->attributes($input, $facility, $kind, $active));
            if (! $facility->exists) {
                $facility->property_id = $property->id;
                $facility->kind = $kind;
                $facility->charge_item_id = $item->id;
                $facility->position = ((int) $facilities->max('position')) + 1;
            }
            $facility->save();
            $this->log($actor, $facility);

            return $facility;
        });
    }

    /** @param array<string, mixed> $input */
    private function saveCharge(User $actor, ChargeItem $item, array $input, bool $active): void
    {
        $attributes = [
            'name' => $input['name'], 'code' => $input['code'], 'category' => TransactionCategory::Facility,
            'description' => $input['description'] ?? null, 'default_amount' => $input['default_amount'] ?? null,
            'charging_unit' => ChargingUnit::PerItem, 'allow_override' => true, 'active' => $active, 'auto_add' => false,
        ];
        if (array_key_exists('tax_ids', $input)) {
            $attributes['tax_ids'] = $input['tax_ids'];
        }
        ($this->updateChargeItem)($actor, $item, $attributes);
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function attributes(array $input, Facility $facility, FacilityKind $kind, bool $active): array
    {
        return [
            'name' => $input['name'], 'description' => $input['description'] ?? null, 'booked_by' => $input['booked_by'],
            'capacity' => $input['capacity'], 'rate_basis' => $input['rate_basis'], 'active' => $active,
            'private_amount' => $input['booked_by'] === FacilityBookedBy::Person->value
                ? (array_key_exists('private_amount', $input) ? $input['private_amount'] : ($facility->private_amount ?? null)) : null,
            'needs_guide' => $kind === FacilityKind::Activity ? (bool) ($input['needs_guide'] ?? $facility->needs_guide ?? false) : ($facility->needs_guide ?? false),
            'needs_boat' => $kind === FacilityKind::Activity ? (bool) ($input['needs_boat'] ?? $facility->needs_boat ?? false) : ($facility->needs_boat ?? false),
        ];
    }

    private function log(User $actor, Facility $facility): void
    {
        if (! $facility->wasRecentlyCreated && ! $facility->wasChanged()) {
            return;
        }
        activity()->performedOn($facility)->causedBy($actor)->event($facility->wasRecentlyCreated ? 'facility.created' : 'facility.updated')
            ->withProperties(['property_id' => $facility->property_id])
            ->tap(static function (Activity $activity) use ($facility): void {
                $activity->property_id = $facility->property_id;
            })->log($facility->wasRecentlyCreated ? 'Facility added' : 'Facility saved');
    }
}
