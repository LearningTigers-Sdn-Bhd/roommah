<?php

declare(strict_types=1);

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Models\GuestRequests\GuestRequest;

final readonly class GuestRequestResult
{
    public function __construct(
        public ?GuestRequest $request,
        public ?GuestRequestRefusal $refusal,
    ) {}

    public static function done(GuestRequest $request): self
    {
        return new self($request, null);
    }

    public static function refused(GuestRequestRefusal $refusal): self
    {
        return new self(null, $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
