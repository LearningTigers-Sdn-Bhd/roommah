<?php

declare(strict_types=1);

namespace App\Data\NightAudit;

use App\Actions\NightAudit\RecordAuditException;
use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStep;
use App\Models\NightAudit\NightAuditException;
use Spatie\LaravelData\Data;

final class AuditExceptionData extends Data
{
    public function __construct(
        public int $id,
        public AuditStep $step,
        public AuditExceptionType $type,
        public ?int $reservation_unit_id,
        public ?int $add_on_id,
        public string $code,
        public string $message,
        public ?string $resolved_at,
        public ?int $resolved_by,
        public ?string $resolution_reason,
    ) {}

    public static function fromException(NightAuditException $row, string $message): self
    {
        return new self($row->id, $row->step, $row->type, $row->reservation_unit_id, $row->add_on_id,
            RecordAuditException::safeCode($row->message), $message, $row->resolved_at?->toIso8601String(), $row->resolved_by, $row->resolution_reason);
    }
}
