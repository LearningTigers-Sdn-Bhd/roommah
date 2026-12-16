<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Catalogues\SeedCatalogueDefaults;
use App\Actions\Reservations\SeedBookingSources;
use App\Models\Property\Property;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final class SeedPropertyCataloguesCommand extends Command
{
    protected $signature = 'catalogues:seed {property? : Property code to seed (omit to seed all properties)}';

    protected $description = 'Seed default transaction codes, charge items, payment methods, taxes, discounts, room revenue policies and booking sources.';

    public function handle(SeedCatalogueDefaults $seedCatalogueDefaults, SeedBookingSources $seedBookingSources): int
    {
        $code = $this->argument('property');

        if (is_string($code) && trim($code) !== '') {
            $normalized = Str::upper(trim($code));
            $property = Property::query()->where('code', $normalized)->first();

            if ($property === null) {
                $this->components->error(sprintf('Property %s was not found.', $normalized));

                return self::FAILURE;
            }

            $seedCatalogueDefaults($property);
            $seedBookingSources($property);
            $this->components->info(sprintf('Seeded catalogues for property %s.', $property->code));

            return self::SUCCESS;
        }

        $seeded = 0;

        Property::query()->orderBy('id')->chunkById(50, function (Collection $properties) use ($seedCatalogueDefaults, $seedBookingSources, &$seeded): void {
            /** @var Property $property */
            foreach ($properties as $property) {
                $seedCatalogueDefaults($property);
                $seedBookingSources($property);
                $seeded++;
            }
        });

        $this->components->info(sprintf('Seeded catalogues for %d %s.', $seeded, Str::plural('property', $seeded)));

        return self::SUCCESS;
    }
}
