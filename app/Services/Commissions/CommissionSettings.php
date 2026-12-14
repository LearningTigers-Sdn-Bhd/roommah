<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Data\Commissions\CommissionRateData;
use App\Data\Commissions\CommissionRatesPageData;
use App\Data\Commissions\PropertyCommissionPeriodData;
use App\Data\Commissions\PropertyCommissionPeriodsPageData;
use App\Data\Commissions\PropertyCommissionServiceData;
use App\Enums\Commissions\CommissionService;
use App\Models\Commissions\CommissionRate;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;

final class CommissionSettings
{
    public function __construct(private readonly PayoutCycle $cycle) {}

    public function rates(): CommissionRatesPageData
    {
        $today = $this->cycle->today()->toDateString();
        $current = [];
        $rates = [];
        foreach (CommissionRate::query()->orderBy('service')->orderByDesc('effective_from')->get() as $rate) {
            $service = $rate->service->value;
            $effective = $rate->effective_from->toDateString();
            $status = match (true) {
                $effective > $today => ['value' => 'scheduled', 'label' => __('Scheduled'), 'tone' => 'info'],
                isset($current[$service]) => ['value' => 'past', 'label' => __('Past'), 'tone' => 'neutral'],
                default => ['value' => 'current', 'label' => __('Current'), 'tone' => 'success'],
            };
            if ($effective <= $today) {
                $current[$service] = true;
            }
            $rates[] = new CommissionRateData($rate->id, $rate->service, $this->label($rate->service), $rate->rate, $effective, $status);
        }

        return new CommissionRatesPageData($rates, array_map(
            fn (CommissionService $service): array => ['value' => $service->value, 'label' => $this->label($service)],
            CommissionService::cases(),
        ));
    }

    public function periods(Property $property): PropertyCommissionPeriodsPageData
    {
        $today = $this->cycle->today()->toDateString();
        $history = [];
        $next = [];
        $periods = PropertyCommissionPeriod::query()->where('property_id', $property->id)
            ->with('creator:id,name')->orderByDesc('starts_on')->orderByDesc('id')->get();
        foreach ($periods as $period) {
            $row = PropertyCommissionPeriodData::fromPeriod($period, $today, $this->label($period->service));
            $history[] = $row;
            if ($row->endsOn === null || $row->endsOn >= $today) {
                $next[$period->service->value] = $row;
            }
        }

        // The newest rate already in force for each service.
        $rates = [];
        foreach (CommissionRate::query()->where('effective_from', '<=', $today)->orderByDesc('effective_from')->get(['service', 'rate']) as $rate) {
            $rates[$rate->service->value] ??= $rate->rate;
        }
        $services = array_map(fn (CommissionService $service): PropertyCommissionServiceData => new PropertyCommissionServiceData(
            $service,
            $this->label($service),
            $rates[$service->value] ?? null,
            $next[$service->value] ?? null,
        ), CommissionService::cases());

        return new PropertyCommissionPeriodsPageData(['code' => $property->code, 'name' => $property->name], $services, $history);
    }

    private function label(CommissionService $service): string
    {
        return match ($service) {
            CommissionService::BookingEngine => __('Booking Engine'),
            CommissionService::ChannelManager => __('Channel Manager'),
        };
    }
}
