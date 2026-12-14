<?php

declare(strict_types=1);

namespace App\Events\Companies;

use App\Models\Companies\Company;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired inside the create transaction, so a listener that throws a validation error rolls the company back.
 */
final readonly class CompanyCreated
{
    use Dispatchable;

    public function __construct(
        public User $actor,
        public Company $company,
        public ?string $portalEmail,
        public string $portalEmailKey,
    ) {}
}
