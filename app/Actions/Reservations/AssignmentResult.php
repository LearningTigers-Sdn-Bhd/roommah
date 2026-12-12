<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use Carbon\CarbonInterface;

final readonly class AssignmentResult
{
    public const string REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const string REFUSAL_DAY_USE_UNIT = 'day_use_unit';

    public const string REFUSAL_ROOM_NOT_FOUND = 'room_not_found';

    public const string REFUSAL_BED_NOT_FOUND = 'bed_not_found';

    public const string REFUSAL_ROOM_NOT_FREE = 'room_not_free';

    public const string REFUSAL_BED_NOT_FREE = 'bed_not_free';

    private function __construct(
        public ?string $refusal,
        public ?CarbonInterface $date = null,
    ) {}

    public static function assigned(): self
    {
        return new self(null);
    }

    public static function refused(string $code, ?CarbonInterface $date = null): self
    {
        return new self($code, $date);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
