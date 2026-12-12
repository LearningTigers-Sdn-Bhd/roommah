<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum DefaultRoleEnum: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case FrontDesk = 'front_desk';
    case Housekeeping = 'housekeeping';
    case Finance = 'finance';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Manager => __('Manager'),
            self::FrontDesk => __('Front desk'),
            self::Housekeeping => __('Housekeeping'),
            self::Finance => __('Finance'),
        };
    }

    /**
     * @return list<PermissionEnum>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => PermissionEnum::cases(),
            self::Manager => [
                PermissionEnum::SettingsManage,
                PermissionEnum::StaffView,
                PermissionEnum::StaffManage,
                PermissionEnum::RoomsView,
                PermissionEnum::RoomsManage,
                PermissionEnum::RoomsBlock,
                PermissionEnum::RatesView,
                PermissionEnum::RatesManage,
                PermissionEnum::RatesOverrideRestrictions,
                PermissionEnum::GuestsView,
                PermissionEnum::GuestsManage,
                PermissionEnum::GuestsBlacklist,
                PermissionEnum::GuestsViewDocuments,
                PermissionEnum::GuestsMerge,
                PermissionEnum::ReservationsView,
                PermissionEnum::ReservationsManage,
                PermissionEnum::ReservationsChangePrice,
            ],
            self::FrontDesk => [
                PermissionEnum::RoomsBlock,
                PermissionEnum::RatesView,
                PermissionEnum::GuestsView,
                PermissionEnum::GuestsManage,
                PermissionEnum::GuestsViewDocuments,
                PermissionEnum::ReservationsView,
                PermissionEnum::ReservationsManage,
            ],
            self::Housekeeping => [
                PermissionEnum::RatesView,
            ],
            self::Finance => [
                PermissionEnum::RatesView,
                PermissionEnum::GuestsView,
                PermissionEnum::ReservationsView,
                PermissionEnum::ReservationsChangePrice,
            ],
        };
    }
}
