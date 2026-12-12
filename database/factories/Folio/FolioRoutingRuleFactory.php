<?php

declare(strict_types=1);

namespace Database\Factories\Folio;

use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Folio\RoutingRuleSource;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Reservations\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FolioRoutingRule>
 */
final class FolioRoutingRuleFactory extends Factory
{
    protected $model = FolioRoutingRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory(),
            'reservation_unit_id' => null,
            'category' => TransactionCategory::Room,
            'transaction_code_id' => null,
            'target_folio_id' => function (array $attributes): int {
                /** @var Reservation $reservation */
                $reservation = Reservation::query()->whereKey($attributes['reservation_id'])->firstOrFail();

                return Folio::factory()->create([
                    'property_id' => $reservation->property_id,
                    'reservation_id' => $reservation->id,
                ])->id;
            },
            'source' => RoutingRuleSource::BillingMode,
        ];
    }
}
