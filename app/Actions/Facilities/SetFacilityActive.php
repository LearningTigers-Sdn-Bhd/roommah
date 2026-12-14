<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetFacilityActive
{
    public function __construct(private readonly UpdateChargeItem $updateChargeItem) {}

    public function __invoke(User $actor, Facility $facility, bool $active): void
    {
        DB::transaction(function () use ($actor, $facility, $active): void {
            Property::query()->whereKey($facility->property_id)->lockForUpdate()->firstOrFail(['id']);
            $facility = Facility::query()->where('property_id', $facility->property_id)->where('kind', $facility->kind)
                ->with('chargeItem.transactionCode')->lockForUpdate()->findOrFail($facility->id);
            if ($facility->active === $active) {
                return;
            }
            $item = $facility->chargeItem;
            ($this->updateChargeItem)($actor, $item, [
                'name' => $item->name, 'code' => $item->transactionCode->code, 'category' => TransactionCategory::Facility,
                'default_amount' => $item->default_amount, 'active' => $active,
            ]);
            $facility->forceFill(['active' => $active])->save();
        });
    }
}
