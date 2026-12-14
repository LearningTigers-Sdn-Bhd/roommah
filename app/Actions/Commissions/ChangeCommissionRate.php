<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Enums\Commissions\CommissionService;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\CommissionRate;
use App\Models\User;
use App\Services\Commissions\PayoutCycle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class ChangeCommissionRate
{
    public function __construct(private readonly PayoutCycle $cycle) {}

    public function __invoke(User $admin, CommissionService $service, string $rate, string $effectiveFrom): void
    {
        if ($effectiveFrom < $this->cycle->today()->toDateString()) {
            throw ActionRefused::because(__('Choose today or a later date.'), 'commission_rate_past');
        }

        try {
            DB::transaction(function () use ($admin, $service, $rate, $effectiveFrom): void {
                $row = CommissionRate::query()->create([
                    'service' => $service,
                    'rate' => $rate,
                    'effective_from' => $effectiveFrom,
                    'created_by' => $admin->id,
                ]);

                activity()->causedBy($admin)->event('commission.rate-created')->withProperties([
                    'rate_id' => $row->id, 'service' => $service->value, 'rate' => $row->rate, 'effective_from' => $effectiveFrom,
                ])->log('Commission rate created');
            });
        } catch (UniqueConstraintViolationException) {
            throw ActionRefused::because(__('This service already has a rate from that date. Choose another date.'), 'commission_rate_exists');
        }
    }
}
