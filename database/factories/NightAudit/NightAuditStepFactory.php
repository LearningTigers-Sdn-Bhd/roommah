<?php

declare(strict_types=1);

namespace Database\Factories\NightAudit;

use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditStep;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NightAuditStep>
 */
final class NightAuditStepFactory extends Factory
{
    protected $model = NightAuditStep::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'night_audit_id' => NightAudit::factory(),
            'property_id' => fn (array $attributes): int => NightAudit::query()->whereKey($attributes['night_audit_id'])->value('property_id'),
            'step' => AuditStep::PostRoomCharges,
            'status' => AuditStepStatus::Completed,
            'processed_count' => 0,
            'failed_count' => 0,
            'cursor_id' => null,
            'started_at' => now(),
            'finished_at' => fn (array $attributes): ?CarbonInterface => $attributes['status'] === AuditStepStatus::Running ? null : now(),
            'error_message' => null,
        ];
    }
}
