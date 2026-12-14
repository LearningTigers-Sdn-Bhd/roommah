<?php

declare(strict_types=1);

namespace App\Jobs\NightAudit;

use App\Actions\NightAudit\RunNightAudit;
use App\Enums\NightAudit\AuditTrigger;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

final class RunNightAuditJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 55;

    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $businessDateId,
        public readonly AuditTrigger $trigger,
        public readonly ?int $actorId = null,
        public readonly bool $force = false,
        public readonly ?string $reason = null,
        public readonly ?int $resumeAttempt = null,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->propertyId;
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->uniqueId()))->dontRelease()->expireAfter($this->uniqueFor)];
    }

    public function handle(RunNightAudit $run): void
    {
        $property = Property::query()->find($this->propertyId);

        if ($property === null) {
            return;
        }

        $actor = $this->actorId === null ? null : User::query()->find($this->actorId);

        try {
            $run($property, $this->businessDateId, $this->trigger, $actor, $this->force, $this->reason, $this->resumeAttempt);
        } catch (ActionRefused $refusal) {
            Log::info('Night audit job refused', ['property_id' => $property->id, 'business_date_id' => $this->businessDateId, 'code' => $refusal->errorCode]);
        }
    }
}
