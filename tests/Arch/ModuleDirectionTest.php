<?php

declare(strict_types=1);

use Tests\Support\PhpFileInspector;

/**
 * Module levels from docs/architecture.md.
 * A module may use modules at the same level or lower, never higher.
 * Within one level, two modules must not depend on each other in both directions.
 * Models are exempt so Eloquent relations may point at any model.
 */
const MODULE_LEVELS = [
    // Level 9
    'Reports' => 9,
    'Portal' => 9,
    'Group' => 9,
    'Onboarding' => 9,
    'AiAssistant' => 9,
    // Level 8
    'NightAudit' => 8,
    'Channels' => 8,
    'BookingEngine' => 8,
    'SelfCheckIn' => 8,
    'DoorLocks' => 8,
    'Owners' => 8,
    'CityLedger' => 8,
    'Commissions' => 8,
    'EInvoice' => 8,
    'Webhooks' => 8,
    'Meals' => 8,
    'Packages' => 8,
    'Boats' => 8,
    'Facilities' => 8,
    'Events' => 8,
    'Transfers' => 8,
    'Transportation' => 8,
    'Kiosk' => 8,
    // Level 7
    'FrontDesk' => 7,
    'Registration' => 7,
    'Housekeeping' => 7,
    'GuestRequests' => 7,
    // Level 6
    'Reservations' => 6,
    // Level 5
    'Folio' => 5,
    'Payments' => 5,
    // Level 4
    'Rates' => 4,
    'Availability' => 4,
    // Level 3
    'Catalogues' => 3,
    'Rooms' => 3,
    'Guests' => 3,
    'Companies' => 3,
    // Level 2
    'Property' => 2,
    'Staff' => 2,
    'Notifications' => 2,
    'BusinessDates' => 2,
    // Level 1
    'Accounts' => 1,
    'Platform' => 1,
    // Level 0
    'Support' => 0,
];

/**
 * Folders inside the module layers that are not modules.
 */
const NON_MODULE_FOLDERS = [
    'Api', // Controllers/Api/{Family}
    'Fortify',
    'Settings',
];

function resolveModuleFromRelativePath(string $relativePath): ?string
{
    $normalized = str_replace('\\', '/', $relativePath);

    if (str_starts_with($normalized, 'app/Models/')) {
        return null;
    }

    if (str_starts_with($normalized, 'app/Support/')) {
        return 'Support';
    }

    if (preg_match('#^app/Http/(?:Controllers|Requests)/([^/]+)/#', $normalized, $matches) === 1) {
        return array_key_exists($matches[1], MODULE_LEVELS) ? $matches[1] : null;
    }

    if (preg_match('#^app/(?:Actions|Services|Data|Enums|Events|Listeners|Jobs|Notifications|Policies)/([^/]+)/#', $normalized, $matches) === 1) {
        return array_key_exists($matches[1], MODULE_LEVELS) ? $matches[1] : null;
    }

    return null;
}

function resolveModuleFromClassName(string $className): ?string
{
    $className = ltrim($className, '\\');

    if ($className === 'App\\Support' || str_starts_with($className, 'App\\Support\\')) {
        return 'Support';
    }

    if (preg_match('#^App\\\\Http\\\\(?:Controllers|Requests)\\\\([^\\\\]+)(?:\\\\|$)#', $className, $matches) === 1) {
        return array_key_exists($matches[1], MODULE_LEVELS) ? $matches[1] : null;
    }

    if (preg_match('#^App\\\\(?:Actions|Services|Data|Enums|Events|Listeners|Jobs|Notifications|Policies|Models)\\\\([^\\\\]+)(?:\\\\|$)#', $className, $matches) === 1) {
        return array_key_exists($matches[1], MODULE_LEVELS) ? $matches[1] : null;
    }

    return null;
}

/**
 * @return array{upward: list<string>, cycles: list<string>}
 */
function inspectModuleDependencies(): array
{
    $upwardViolations = [];
    /** @var array<string, array<string, string>> $sameRowEdges */
    $sameRowEdges = [];

    foreach (PhpFileInspector::phpFilesIn('app') as $filePath) {
        $relativePath = PhpFileInspector::relativePath($filePath);
        $sourceModule = resolveModuleFromRelativePath($relativePath);

        if ($sourceModule === null) {
            continue;
        }

        $sourceLevel = MODULE_LEVELS[$sourceModule];

        foreach (PhpFileInspector::referencedClasses($filePath) as $className) {
            if (! str_starts_with($className, 'App\\')) {
                continue;
            }

            $targetModule = resolveModuleFromClassName($className);

            if ($targetModule === null || $targetModule === $sourceModule) {
                continue;
            }

            $targetLevel = MODULE_LEVELS[$targetModule];

            if ($targetLevel > $sourceLevel) {
                $upwardViolations[] = sprintf(
                    '%s (%s L%d) -> %s (%s L%d)',
                    $relativePath,
                    $sourceModule,
                    $sourceLevel,
                    $className,
                    $targetModule,
                    $targetLevel,
                );
            } elseif ($targetLevel === $sourceLevel) {
                $sameRowEdges[$sourceModule][$targetModule] ??= $relativePath;
            }
        }
    }

    $cycleViolations = [];

    foreach ($sameRowEdges as $from => $targets) {
        foreach ($targets as $to => $fromFile) {
            if ($from < $to && isset($sameRowEdges[$to][$from])) {
                $cycleViolations[] = sprintf(
                    '%s <-> %s (%s and %s)',
                    $from,
                    $to,
                    $fromFile,
                    $sameRowEdges[$to][$from],
                );
            }
        }
    }

    return [
        'upward' => $upwardViolations,
        'cycles' => $cycleViolations,
    ];
}

test('modules only depend on the same level or lower', function () {
    $result = inspectModuleDependencies();

    expect($result['upward'])->toBeEmpty(
        'Upward module dependencies found: '.implode('; ', $result['upward']),
    );
});

test('modules in the same row do not depend on each other in both directions', function () {
    $result = inspectModuleDependencies();

    expect($result['cycles'])->toBeEmpty(
        'Same-row mutual module dependencies found: '.implode('; ', $result['cycles']),
    );
});

// The direction test skips folders it does not know, so an unknown one must fail.
test('every module folder is a known module', function () {
    $unknown = [];

    foreach ([
        'Actions', 'Services', 'Data', 'Models', 'Enums', 'Events', 'Listeners', 'Jobs',
        'Notifications', 'Policies', 'Http/Controllers', 'Http/Requests',
    ] as $layer) {
        foreach (glob(dirname(__DIR__, 2)."/app/{$layer}/*", GLOB_ONLYDIR) ?: [] as $folder) {
            $module = basename($folder);

            if (! array_key_exists($module, MODULE_LEVELS) && ! in_array($module, NON_MODULE_FOLDERS, true)) {
                $unknown[] = "app/{$layer}/{$module}";
            }
        }
    }

    expect($unknown)->toBeEmpty(
        'Unknown modules. Use a module from docs/architecture.md: '.implode(', ', $unknown),
    );
});
