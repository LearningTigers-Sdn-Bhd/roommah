<?php

declare(strict_types=1);

namespace App\Data\NightAudit;

use App\Enums\NightAudit\AuditCheck;

final readonly class ReadinessGroup
{
    public string $label;

    public string $severity;

    /**
     * @param  list<ReadinessEntry>  $entries
     * @param  list<string>  $allowed_actions
     */
    public function __construct(
        public AuditCheck $check,
        public int $reservation_id,
        public string $detail,
        public array $entries,
        public array $allowed_actions,
        public ?string $amount = null,
        public ?string $currency = null,
        public ?string $advice = null,
        public ?string $no_show_fee = null,
    ) {
        $this->label = $check->label();
        $this->severity = $check->isBlocker() ? 'blocker' : 'warning';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            ...get_object_vars($this),
            'check' => $this->check->value,
            'entries' => array_map(static fn (ReadinessEntry $entry): array => $entry->toArray(), $this->entries),
        ];
    }
}
