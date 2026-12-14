<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Models\Property\Property;
use App\Models\Transportation\TransportRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetVanJobDone
{
    public function __construct(private readonly VanJob $jobs) {}

    public function __invoke(User $actor, Property $property, TransportRun $run, bool $done): void
    {
        DB::transaction(function () use ($actor, $property, $run, $done): void {
            $run = $this->jobs->lock($property, $run);
            if (($run->done_at !== null) === $done) {
                return;
            }

            $run->update([
                'done_at' => $done ? now() : null,
                'done_by' => $done ? $actor->id : null,
            ]);
            $this->jobs->log($actor, $property, $run, $done ? 'van_job.done' : 'van_job.undone', $done ? 'Van job done' : 'Van job not done');
        });
    }
}
