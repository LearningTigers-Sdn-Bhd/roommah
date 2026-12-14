<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Commissions\GenerateDraftVouchers;
use App\Models\Property\Property;
use App\Services\Commissions\PayoutCycle;
use Illuminate\Console\Command;

final class GenerateDraftVouchersCommand extends Command
{
    protected $signature = 'commissions:generate-vouchers';

    protected $description = 'Generate payout vouchers for the last closed payout cycle';

    public function handle(GenerateDraftVouchers $generate, PayoutCycle $cycle): int
    {
        $day = $cycle->today();
        foreach (Property::query()->with('settings')->lazyById() as $property) {
            $generate($property, $day);
        }

        return self::SUCCESS;
    }
}
