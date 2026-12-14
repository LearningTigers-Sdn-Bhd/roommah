<?php

declare(strict_types=1);

namespace App\Data\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityKind;
use App\Enums\Facilities\FacilityRateBasis;
use App\Models\Catalogues\Tax;
use App\Models\Facilities\Facility;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FacilityData extends Data
{
    /** @param list<int> $taxIds
     * @param  list<string>  $sessionStarts
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public FacilityKind $kind,
        public FacilityBookedBy $bookedBy,
        public int $capacity,
        public FacilityRateBasis $rateBasis,
        public ?string $defaultAmount,
        public ?string $privateAmount,
        public string $code,
        public bool $active,
        public bool $needsGuide,
        public bool $needsBoat,
        public array $taxIds,
        public array $sessionStarts,
    ) {}

    public static function fromModel(Facility $facility): self
    {
        $item = $facility->chargeItem;

        return new self(
            $facility->id, $facility->name, $facility->description, $facility->kind, $facility->booked_by, $facility->capacity,
            $facility->rate_basis, $item->default_amount, $facility->private_amount, $item->transactionCode->code,
            $facility->active, $facility->needs_guide, $facility->needs_boat,
            array_values($item->taxes->map(fn (Tax $tax): int => $tax->id)->all()),
            array_values($facility->sessions->map(fn ($session): string => substr($session->starts_at, 0, 5))->all()),
        );
    }
}
