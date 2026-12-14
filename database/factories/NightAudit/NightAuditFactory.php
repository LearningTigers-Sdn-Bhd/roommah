<?php

declare(strict_types=1);

namespace Database\Factories\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Models\BusinessDates\BusinessDate;
use App\Models\NightAudit\NightAudit;
use Carbon\CarbonInterface;
use Database\Factories\BusinessDates\BusinessDateFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<NightAudit>
 */
final class NightAuditFactory extends Factory
{
    protected $model = NightAudit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => AuditStatus::Running,
            'property_id' => null,
            'business_date_id' => function (array $attributes): BusinessDateFactory {
                $date = BusinessDate::factory()->state(['date' => now()->subDay()->toDateString()]);
                if ($attributes['property_id'] !== null) {
                    $date = $date->state(['property_id' => $attributes['property_id']]);
                }

                return $attributes['status'] === AuditStatus::Completed
                    ? $date->closed()
                    : $date->state(['status' => BusinessDateStatus::Auditing]);
            },
            'trigger' => AuditTrigger::Manual,
            'attempt' => 1,
            'owner_token' => (string) Str::uuid(),
            'started_at' => now(),
            'completed_at' => fn (array $attributes): ?CarbonInterface => $attributes['status'] === AuditStatus::Completed ? now() : null,
            'run_by' => null,
            'forced' => false,
            'force_reason' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (NightAudit $audit): void {
            if (! isset($audit->getAttributes()['property_id'])) {
                $audit->property_id = BusinessDate::query()->whereKey($audit->business_date_id)->value('property_id');
            }
        });
    }

    public function failed(): static
    {
        return $this->state(['status' => AuditStatus::Failed]);
    }

    public function completed(): static
    {
        return $this->state(['status' => AuditStatus::Completed]);
    }
}
