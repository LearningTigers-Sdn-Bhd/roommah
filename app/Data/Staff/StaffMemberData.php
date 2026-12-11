<?php

declare(strict_types=1);

namespace App\Data\Staff;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StaffMemberData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public ?int $role_id,
        public ?string $role_name,
        public bool $is_owner,
        public ?string $deactivated_at,
        public string $created_at,
    ) {}
}
