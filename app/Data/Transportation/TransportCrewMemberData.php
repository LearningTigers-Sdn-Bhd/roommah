<?php

declare(strict_types=1);

namespace App\Data\Transportation;

use App\Models\Transportation\TransportCrewMember;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TransportCrewMemberData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $phone,
        public ?string $worksFor,
        public bool $active,
    ) {}

    public static function fromModel(TransportCrewMember $member): self
    {
        return new self($member->id, $member->name, $member->phone, $member->works_for, $member->active);
    }
}
