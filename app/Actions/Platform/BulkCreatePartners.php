<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Data\Platform\PartnerSignInData;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BulkCreatePartners
{
    public function __construct(private readonly CreatePartnerWithTemporaryPassword $create) {}

    /**
     * All rows or none.
     *
     * @param  list<array{partner_name: string, name: string, email: string}>  $rows
     * @return list<PartnerSignInData>
     */
    public function __invoke(User $admin, array $rows): array
    {
        return DB::transaction(fn (): array => array_map(
            fn (array $row): PartnerSignInData => ($this->create)($admin, $row['partner_name'], $row['name'], $row['email']),
            $rows,
        ));
    }
}
