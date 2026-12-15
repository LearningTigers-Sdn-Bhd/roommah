<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Actions\Folio\PostingResult;
use App\Actions\Folio\ReverseLine;
use App\Exceptions\ActionRefused;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReversePackageNights
{
    public function __construct(private ReverseLine $reverse) {}

    public function __invoke(?User $actor, ReservationUnit $unit): void
    {
        if (! $unit->ratePlan()->where('property_id', $unit->property_id)->packages()->exists()) {
            return;
        }
        $fares = DB::table('unit_transport_leg_add_ons')->select('unit_add_on_id')
            ->whereIn('unit_transport_leg_id', UnitTransportLeg::query()->where('property_id', $unit->property_id)->where('reservation_unit_id', $unit->id)->select('id'));
        $lines = FolioLine::query()->where('property_id', $unit->property_id)
            ->where(fn ($q) => $q->where(fn ($nights) => $nights->where('source_type', (new UnitNight)->getMorphClass())->whereIn('source_id', $unit->nights()->select('id')))
                ->orWhere(fn ($addons) => $addons->where('source_type', (new UnitAddOn)->getMorphClass())->whereIn('source_id', $fares)))
            ->whereNull('parent_line_id')->whereNull('reversal_of_id')->whereDoesntHave('reversal')->orderBy('id')->get();
        foreach ($lines as $line) {
            $result = ($this->reverse)($actor, $line);
            if ($result->isRefused() && $result->refusal !== PostingResult::REFUSAL_ALREADY_REVERSED) {
                throw ActionRefused::because(__('Reopen the folio and business date before cancelling the package.'), (string) $result->refusal);
            }
        }
    }
}
