<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Models\Property\Property;
use App\Models\Transportation\TransportRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteVanJob
{
    public function __construct(private readonly VanJob $jobs) {}

    public function __invoke(User $actor, Property $property, TransportRun $run): void
    {
        DB::transaction(function () use ($actor, $property, $run): void {
            $run = $this->jobs->lock($property, $run);
            $this->jobs->ensureEditable($property, $run->date->toDateString(), $run);
            $run->delete();
            $this->jobs->log($actor, $property, $run, 'van_job.deleted', 'Van job deleted', ['vehicle_id' => $run->vehicle_id]);
        });
    }
}
