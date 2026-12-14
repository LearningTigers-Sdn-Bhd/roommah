<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\RecommendationData;
use App\Enums\Onboarding\Step;
use App\Enums\Onboarding\StepState;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class RecommendedSetup
{
    public function __construct(private readonly OnboardingProgress $progress) {}

    /** @return list<RecommendationData> */
    public function __invoke(Property $property): array
    {
        $dismissals = DB::table('recommended_item_dismissals')->where('property_id', $property->id)->pluck('item')->all();
        $items = [
            'logo' => [__('Property logo'), 'property.settings.profile', $property->hasMedia(Property::LOGO)],
            'room-revenue' => [__('No-show and cancellation charges'), 'catalogues.room-revenue.index', RoomRevenuePolicy::query()
                ->where('property_id', $property->id)->where('charge_mode', '<>', 'free')->exists()],
            'operating-rules' => [__('Missed arrivals and overdue departures'), 'property.settings.general', false],
            'payment-surcharges' => [__('Payment surcharges'), 'catalogues.payment-methods.index',
                $property->paymentMethods()->active()->where('surcharge_type', '<>', 'none')->exists()],
            'room-groups' => [__('Room groups'), 'rooms.rooms.index', $property->roomGroups()->exists()],
        ];

        $skips = DB::table('onboarding_skips')->where('property_id', $property->id)->pluck('step')->all();
        foreach ([Step::Team, Step::Companies, Step::ChargeItems, Step::Discounts] as $step) {
            if (in_array($step->value, $skips, true)) {
                $items['skipped:'.$step->value] = [
                    $step->label(), $step->settingsRoutes()[0],
                    $this->progress->check($property, $step, false) === StepState::Done,
                ];
            }
        }

        $result = [];
        foreach ($items as $key => [$label, $route, $done]) {
            $result[] = new RecommendationData($key, $label, route($route, $property, absolute: false), $done, in_array($key, $dismissals, true));
        }

        return $result;
    }
}
