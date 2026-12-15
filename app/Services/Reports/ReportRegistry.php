<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reports\ReportKey;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\User;
use LogicException;

/**
 * The one place that knows which report class belongs to a key. The definitions come from the container tag
 * `report-definitions`, so a new report is one line in `ReportServiceProvider`. The registry answers what the routes
 * need: the definition of a key, whether a key is known, and which keys are open for a property.
 */
final class ReportRegistry
{
    /** @var array<string, ReportDefinition> */
    private array $definitions = [];

    /**
     * @param  iterable<ReportDefinition>  $definitions
     */
    public function __construct(iterable $definitions)
    {
        foreach ($definitions as $definition) {
            $this->definitions[$definition->key()->value] = $definition;
        }
    }

    public function definition(ReportKey $key): ReportDefinition
    {
        return $this->definitions[$key->value] ?? throw new LogicException("No report definition is registered for [{$key->value}].");
    }

    /** @return array<string, array<string, string>> */
    public function menu(Property $property, User $user): array
    {
        $menu = [];
        $documents = $user->can(PermissionEnum::GuestsViewDocuments->value);
        foreach ($this->availableKeys($property) as $key) {
            $report = $this->definition($key);
            if ($documents || ! $report->needsDocumentPermission()) {
                $menu[$report->category()->label()][$key->value] = $report->label();
            }
        }

        return $menu;
    }

    public function has(ReportKey $key): bool
    {
        return isset($this->definitions[$key->value]);
    }

    /**
     * The keys that are open for the property, in registry order.
     *
     * @return list<ReportKey>
     */
    public function availableKeys(Property $property): array
    {
        return array_values(array_filter(
            ReportKey::cases(),
            fn (ReportKey $key): bool => $this->has($key) && $this->definition($key)->available($property),
        ));
    }
}
