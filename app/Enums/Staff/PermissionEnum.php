<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PermissionEnum: string
{
    case SettingsManage = 'settings.manage';
    case StaffView = 'staff.view';
    case StaffManage = 'staff.manage';
    case RolesManage = 'roles.manage';
    case RoomsView = 'rooms.view';
    case RoomsManage = 'rooms.manage';
    case RoomsBlock = 'rooms.block';
    case RatesView = 'rates.view';
    case RatesManage = 'rates.manage';
    case RatesOverrideRestrictions = 'rates.override-restrictions';

    public function label(): string
    {
        return match ($this) {
            self::SettingsManage => __('Manage property settings'),
            self::StaffView => __('View staff'),
            self::StaffManage => __('Manage staff'),
            self::RolesManage => __('Manage roles'),
            self::RoomsView => __('View rooms and room types'),
            self::RoomsManage => __('Manage rooms and room types'),
            self::RoomsBlock => __('Block rooms and beds'),
            self::RatesView => __('View rate calendar'),
            self::RatesManage => __('Manage daily rates and restrictions'),
            self::RatesOverrideRestrictions => __('Book past rate restrictions'),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::SettingsManage,
            self::StaffView,
            self::StaffManage,
            self::RolesManage,
            self::RoomsView,
            self::RoomsManage,
            self::RoomsBlock => __('Setup'),
            self::RatesView,
            self::RatesManage,
            self::RatesOverrideRestrictions => __('Rates'),
        };
    }
}
