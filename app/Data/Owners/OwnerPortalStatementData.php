<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Models\Owners\OwnerStatement;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One issued statement in the owner's list. The operator amount, revenue base notes and snapshot are not here.
 */
#[TypeScript]
final class OwnerPortalStatementData extends Data
{
    public function __construct(
        public string $month,
        public int $revision,
        public string $ownerAmount,
        public string $currency,
        public string $issuedAt,
        public OwnerPortalPaymentData $payment,
    ) {}

    public static function fromStatement(OwnerStatement $statement, OwnerPortalPaymentData $payment): self
    {
        return new self(
            month: $statement->month->format('Y-m'),
            revision: $statement->revision,
            ownerAmount: $statement->owner_amount,
            currency: $statement->currency,
            issuedAt: $statement->issued_at->toDateString(),
            payment: $payment,
        );
    }
}
