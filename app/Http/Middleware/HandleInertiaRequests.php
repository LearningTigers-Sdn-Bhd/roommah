<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\Accounts\AuthUserData;
use App\Data\Property\CurrentPropertyData;
use App\Data\Property\PropertySummaryData;
use App\Data\Staff\PropertyPermissionsData;
use App\Enums\Staff\PermissionEnum;
use App\Enums\Transportation\TransportMode;
use App\Features\AiAssistant;
use App\Features\BookingEngine;
use App\Features\ChannelManager;
use App\Features\DoorLocks;
use App\Features\EInvoicing;
use App\Features\Facilities;
use App\Features\Meals;
use App\Features\Packages;
use App\Features\SelfCheckIn;
use App\Features\Transportation;
use App\Features\UnitOwners;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\AiAssistant\StaffChatInbox;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Commissions\PropertyPayouts;
use App\Services\Group\GroupAccess;
use App\Services\Notifications\NotificationInbox;
use App\Services\Platform\AdminTwoFactor;
use App\Services\Platform\HomePortal;
use App\Services\Reports\ReportRegistry;
use App\Services\Staff\RoleGuard;
use App\Services\Staff\StaffProperties;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Pennant\Feature;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        private readonly StaffProperties $staffProperties,
        private readonly RoleGuard $roleGuard,
        private readonly NotificationInbox $notificationInbox,
        private readonly PropertyPayouts $payouts,
        private readonly PropertyBusinessDate $propertyBusinessDate,
        private readonly PropertyToday $propertyToday,
        private readonly AdminTwoFactor $adminTwoFactor,
        private readonly HomePortal $homePortal,
        private readonly GroupAccess $groupAccess,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $property = $request->route('property');
        $currentProperty = $property instanceof Property && $user instanceof User
            ? CurrentPropertyData::fromProperty($property)
            : null;
        $propertyPermissions = $property instanceof Property && $user instanceof User
            ? new PropertyPermissionsData($this->roleGuard->actorPermissions($property, $user))
            : null;
        $properties = $user instanceof User ? $this->staffProperties->accessibleProperties($user) : null;
        $accessibleProperties = $properties !== null
            ? $properties
                ->map(static fn (Property $item): PropertySummaryData => PropertySummaryData::fromProperty($item))
                ->values()
                ->all()
            : [];

        $unreadNotificationsCount = $property instanceof Property && $user instanceof User
            ? $this->notificationInbox->unreadCount($user)
            : null;
        $staffProperty = $property instanceof Property && $user instanceof User ? $property : null;

        return [
            ...parent::share($request),
            // For admins on admin and account pages, so the admin menu hides what needs two-factor. Not on property pages.
            'adminRequiresTwoFactor' => ! $property instanceof Property && $user instanceof User && $user->isPlatformAdmin()
                ? $this->adminTwoFactor->isMissingFor($user)
                : null,
            'adminTwoFactorReminder' => ! $property instanceof Property && $user instanceof User && $user->isPlatformAdmin()
                && $user->two_factor_confirmed_at === null,
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? AuthUserData::fromUser($user) : null,
            ],
            // Only off property pages: property pages always use the staff layout, and this costs a query.
            'homePortal' => $user instanceof User && ! $request->is('p/*') ? $this->homePortal->for($user) : null,
            'currentProperty' => $currentProperty,
            'propertyPermissions' => $propertyPermissions,
            'reportMenu' => fn (): array => $staffProperty instanceof Property
                && in_array(PermissionEnum::ReportsView->value, $propertyPermissions->permissions ?? [], true)
                    ? app(ReportRegistry::class)->menu($staffProperty, $user)
                    : [],
            'accessibleProperties' => $accessibleProperties,
            // For the workspace switcher, which only the staff and group layouts show.
            'accessibleGroups' => $properties !== null && $request->is('p/*', 'g/*', 'groups')
                ? fn (): array => $this->groupAccess->switcherFor($properties)
                : [],
            'unreadNotificationsCount' => $unreadNotificationsCount,
            // Closures, so partial reloads that do not ask for them skip the queries.
            'businessDate' => $staffProperty instanceof Property
                ? fn (): string => $this->propertyBusinessDate->date($staffProperty)->toDateString()
                : null,
            'propertyTimeZone' => $staffProperty instanceof Property
                ? fn (): string => $this->propertyToday->timeZone($staffProperty)
                : null,
            'propertyCurrency' => $staffProperty instanceof Property
                ? fn (): string => strtoupper((string) ($staffProperty->settings?->currency ?: 'MYR'))
                : null,
            'currencyDecimals' => $staffProperty instanceof Property
                ? fn (): int => CatalogueRules::currencyDecimals($staffProperty)
                : null,
            'propertyFeatures' => $staffProperty instanceof Property
                ? function () use ($staffProperty, $propertyPermissions): array {
                    // Loads every flag in one query.
                    $features = Feature::for($staffProperty);
                    $features->load([Facilities::class, Transportation::class, BookingEngine::class, ChannelManager::class, UnitOwners::class, DoorLocks::class,
                        SelfCheckIn::class, EInvoicing::class, Meals::class, Packages::class, AiAssistant::class]);
                    $modes = Transportation::modes($staffProperty);

                    return [
                        'facilities' => Feature::for($staffProperty)->active(Facilities::class),
                        'transportation' => $modes !== [],
                        'boat' => in_array(TransportMode::Boat, $modes, true),
                        'road' => in_array(TransportMode::Road, $modes, true),
                        'eInvoicing' => $features->active(EInvoicing::class),
                        'meals' => $features->active(Meals::class),
                        'packages' => $features->active(Packages::class),
                        'aiAssistant' => $features->active(AiAssistant::class),
                        'selfCheckIn' => $features->active(SelfCheckIn::class),
                        'bookingWebsite' => Feature::for($staffProperty)->active(BookingEngine::class),
                        'channels' => Feature::for($staffProperty)->active(ChannelManager::class),
                        'unitOwners' => Feature::for($staffProperty)->active(UnitOwners::class),
                        'doorLocks' => Feature::for($staffProperty)->active(DoorLocks::class),
                        'payouts' => in_array(PermissionEnum::PayoutsView->value, $propertyPermissions->permissions ?? [], true)
                            && $this->payouts->isShown($staffProperty),
                    ];
                }
                : null,
            // After propertyFeatures, which loads the flag this reads.
            'waitingChatsCount' => $staffProperty instanceof Property
                && in_array(PermissionEnum::FrontDeskView->value, $propertyPermissions->permissions ?? [], true)
                    ? fn (): int => Feature::for($staffProperty)->active(AiAssistant::class)
                        ? app(StaffChatInbox::class)->waitingCount($staffProperty) : 0
                    : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
