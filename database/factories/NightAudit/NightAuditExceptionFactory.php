<?php

declare(strict_types=1);

namespace Database\Factories\NightAudit;

use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStep;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NightAuditException>
 */
final class NightAuditExceptionFactory extends Factory
{
    protected $model = NightAuditException::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'night_audit_id' => NightAudit::factory(),
            'property_id' => fn (array $attributes): int => NightAudit::query()->whereKey($attributes['night_audit_id'])->value('property_id'),
            'step' => AuditStep::PostRoomCharges,
            'reservation_unit_id' => null,
            'add_on_id' => null,
            'type' => AuditExceptionType::RoomCharge,
            'message' => 'folio_not_open',
            'resolved_at' => null,
            'resolved_by' => null,
            'resolution_reason' => null,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (): array => ['resolved_at' => now()]);
    }
}
