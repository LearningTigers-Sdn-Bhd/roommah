<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates every row as an Active company, all or nothing. The request has already checked each row.
 */
final class BulkCreateCompanies
{
    public function __construct(private CreateCompany $createCompany) {}

    /**
     * @param  list<array<string, mixed>>  $rows  Validated company fields per row.
     * @return Collection<int, Company>
     */
    public function __invoke(User $actor, Property $property, array $rows): Collection
    {
        $this->assertNoDuplicatesInFile($rows);

        return DB::transaction(fn (): Collection => collect($rows)->map(
            fn (array $row, int $index): Company => ($this->createCompany)(
                $actor,
                $property,
                array_diff_key($row, ['portal_email' => null]),
                $row['portal_email'] ?? null,
                "rows.{$index}.portal_email",
            ),
        )->values());
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function assertNoDuplicatesInFile(array $rows): void
    {
        $seen = [];

        foreach ($rows as $index => $row) {
            $name = mb_strtolower(trim((string) ($row['name'] ?? '')));

            if ($name === '') {
                continue;
            }

            if (isset($seen[$name])) {
                throw ValidationException::withMessages([
                    "rows.{$index}.name" => __('This name appears twice in the file.'),
                ]);
            }

            $seen[$name] = true;
        }
    }
}
