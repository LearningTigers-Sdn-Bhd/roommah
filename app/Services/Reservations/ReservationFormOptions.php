<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Companies\CompanyStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\ConfirmationLetterSetting;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationConfirmationLetter;
use App\Models\Rooms\RoomType;

/**
 * Loads property-scoped lookup options for the booking form (room types, rate plans, add-ons, discounts, companies).
 */
final class ReservationFormOptions
{
    /**
     * @return list<array{locale: string, body: string, custom: bool, show_recipient: bool, show_prices: bool, show_cancellation_policy: bool, show_payment_details: bool}>
     */
    public function confirmationLetters(Reservation $reservation): array
    {
        $template = ConfirmationLetterSetting::query()->where('property_id', $reservation->property_id)->first();
        $letters = ReservationConfirmationLetter::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->get()->keyBy('locale');

        return array_map(static function (string $locale) use ($letters, $template): array {
            $custom = $letters->get($locale);

            return [
                'locale' => $locale,
                'body' => $custom instanceof ReservationConfirmationLetter
                    ? $custom->body
                    : ($template instanceof ConfirmationLetterSetting && $template->default_body !== null
                        ? $template->default_body
                        : ConfirmationLetterBuilder::DEFAULT_BODY),
                'custom' => $custom instanceof ReservationConfirmationLetter,
                'show_recipient' => $custom instanceof ReservationConfirmationLetter ? $custom->show_recipient : true,
                'show_prices' => $custom instanceof ReservationConfirmationLetter ? $custom->show_prices : true,
                'show_cancellation_policy' => $custom instanceof ReservationConfirmationLetter ? $custom->show_cancellation_policy : true,
                'show_payment_details' => $custom instanceof ReservationConfirmationLetter ? $custom->show_payment_details : false,
            ];
        }, ['en', 'ms']);
    }

    /**
     * @return array{
     *     roomTypes: list<array{id: int, name: string, sell_unit: string, max_adults: int, max_children: int}>,
     *     ratePlans: list<array{id: int, name: string, pricing_basis: string, room_type_ids: list<int>, min_rooms: int|null, max_rooms: int|null, company_access: string, company_at_desk: bool, company_market: string, desk_company_ids: list<int|string>}>,
     * }
     */
    public function addUnit(Property $property): array
    {
        $roomTypes = array_values(RoomType::query()
            ->where('property_id', $property->id)
            ->active()
            ->ordered()
            ->get(['id', 'name', 'sell_unit', 'max_adults', 'max_children'])
            ->map(static fn (RoomType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
                'sell_unit' => $type->sell_unit->value,
                'max_adults' => $type->max_adults,
                'max_children' => $type->max_children,
            ])
            ->all());

        $ratePlans = array_values(RatePlan::query()
            ->where('property_id', $property->id)
            ->active()
            ->ordered()
            ->with(['roomTypes:id', 'companies:id'])
            ->get(['id', 'name', 'pricing_basis', 'min_rooms', 'max_rooms', 'company_access', 'company_at_desk', 'company_market'])
            ->map(static fn (RatePlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'pricing_basis' => $plan->pricing_basis->value,
                'room_type_ids' => array_values($plan->roomTypes->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all()),
                'min_rooms' => $plan->min_rooms,
                'max_rooms' => $plan->max_rooms,
                // The form hides a company rate until a company that may use it is picked. AddUnit enforces it.
                'company_access' => $plan->company_access->value,
                'company_at_desk' => $plan->company_at_desk,
                'company_market' => $plan->company_market->value,
                'desk_company_ids' => array_values($plan->companies
                    ->filter(static fn ($company): bool => (bool) $company->getRelationValue('pivot')?->getAttribute('at_desk'))
                    ->modelKeys()),
            ])
            ->all());

        return [
            'roomTypes' => $roomTypes,
            'ratePlans' => $ratePlans,
        ];
    }

    /**
     * @return list<array{id: int, name: string, charging_unit: string, default_amount: string|null, allow_override: bool}>
     */
    public function chargeItems(Property $property): array
    {
        return array_values(ChargeItem::query()
            ->where('property_id', $property->id)
            ->active()
            ->ordered()
            ->get(['id', 'name', 'charging_unit', 'default_amount', 'allow_override'])
            ->map(static fn (ChargeItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'charging_unit' => $item->charging_unit->value,
                'default_amount' => $item->default_amount,
                'allow_override' => $item->allow_override,
            ])
            ->all());
    }

    /**
     * @return list<array{id: int, name: string, type: string, value: string|null}>
     */
    public function roomDiscounts(Property $property): array
    {
        return array_values(Discount::query()
            ->where('property_id', $property->id)
            ->active()
            ->where('scope', DiscountScope::RoomOnly)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'name', 'type', 'value'])
            ->map(static fn (Discount $discount): array => [
                'id' => $discount->id,
                'name' => $discount->name,
                'type' => $discount->type->value,
                'value' => $discount->value,
            ])
            ->all());
    }

    /**
     * @return list<array{id: int, name: string, market: string|null}>
     */
    public function activeCompanies(Property $property): array
    {
        return array_values(Company::query()
            ->where('property_id', $property->id)
            ->where('status', CompanyStatus::Active)
            ->orderBy('name')
            ->get(['id', 'name', 'market'])
            ->map(static fn (Company $company): array => [
                'id' => $company->id,
                'name' => $company->name,
                'market' => $company->market?->value,
            ])
            ->all());
    }
}
