<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\CreateFolio;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Folio\RoutingRuleSource;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Reservations\Reservation;
use Illuminate\Support\Facades\DB;

/**
 * Synchronizes BillingMode routing rules and Master folio for a reservation.
 * Never touches Manual routing rules or deletes folios.
 */
final class SyncRoutingRules
{
    public function __construct(private CreateFolio $createFolio) {}

    public function __invoke(Reservation $reservation): RoutingSyncResult
    {
        return DB::transaction(function () use ($reservation): RoutingSyncResult {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            $liveUnits = $locked->units()
                ->whereNotIn('status', [UnitStatus::Cancelled->value, UnitStatus::NoShow->value])
                ->count();
            $grouped = $locked->company_id !== null || $liveUnits >= 2;
            $routes = $locked->billing_mode !== BillingMode::EachPays;

            $master = $this->activeMaster($locked);
            $created = false;

            if ($master === null && ($locked->company_id !== null || ($routes && $grouped))) {
                $master = ($this->createFolio)($locked, null);
                $created = true;
            }

            $established = $master !== null && FolioRoutingRule::query()
                ->where('reservation_id', $locked->id)
                ->where('source', RoutingRuleSource::BillingMode)
                ->whereNull('reservation_unit_id')
                ->whereNull('transaction_code_id')
                ->where('target_folio_id', $master->id)
                ->exists();

            $needsRule = $routes && $master !== null && ($grouped || $established);
            $category = $locked->billing_mode === BillingMode::MasterPays ? TransactionCategory::Room : null;
            $removed = 0;
            $added = 0;

            $existing = FolioRoutingRule::query()
                ->where('reservation_id', $locked->id)
                ->where('source', RoutingRuleSource::BillingMode)
                ->get();

            foreach ($existing as $rule) {
                $matches = $needsRule
                    && $rule->reservation_unit_id === null
                    && $rule->transaction_code_id === null
                    && $rule->category === $category
                    && $rule->target_folio_id === $master->id;

                if (! $matches) {
                    $rule->delete();
                    $removed++;
                }
            }

            if ($needsRule) {
                $alreadyThere = FolioRoutingRule::query()
                    ->where('reservation_id', $locked->id)
                    ->whereNull('reservation_unit_id')
                    ->whereNull('transaction_code_id')
                    ->where('category', $category?->value)
                    ->exists();

                if (! $alreadyThere) {
                    FolioRoutingRule::query()->create([
                        'reservation_id' => $locked->id,
                        'reservation_unit_id' => null,
                        'category' => $category,
                        'transaction_code_id' => null,
                        'target_folio_id' => $master->id,
                        'source' => RoutingRuleSource::BillingMode,
                    ]);
                    $added++;
                }
            }

            return new RoutingSyncResult(
                masterFolio: $master,
                masterCreated: $created,
                rulesAdded: $added,
                rulesRemoved: $removed,
                unitsWithPostedRoomLines: $added > 0 ? $this->unitsWithPostedRoomLines($locked) : [],
            );
        });
    }

    private function activeMaster(Reservation $reservation): ?Folio
    {
        return Folio::query()
            ->where('reservation_id', $reservation->id)
            ->where('type', FolioType::Master)
            ->where('status', '<>', FolioStatus::Voided)
            ->oldest('id')
            ->first();
    }

    /**
     * @return list<int>
     */
    private function unitsWithPostedRoomLines(Reservation $reservation): array
    {
        return array_values(FolioLine::query()
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->join('transaction_codes', 'transaction_codes.id', '=', 'folio_lines.transaction_code_id')
            ->where('folios.reservation_id', $reservation->id)
            ->where('folios.type', FolioType::Unit->value)
            ->where('transaction_codes.category', TransactionCategory::Room->value)
            ->where('folio_lines.kind', TransactionKind::Charge->value)
            ->whereNull('folio_lines.reversal_of_id')
            ->whereNotIn('folio_lines.id', FolioLine::query()->select('reversal_of_id')->whereNotNull('reversal_of_id'))
            ->distinct()
            ->orderBy('folios.reservation_unit_id')
            ->pluck('folios.reservation_unit_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }
}
