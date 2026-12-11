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

    public function label(): string
    {
        return match ($this) {
            self::SettingsManage => __('Manage property settings'),
            self::StaffView => __('View staff'),
            self::StaffManage => __('Manage staff'),
            self::RolesManage => __('Manage roles'),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::SettingsManage,
            self::StaffView,
            self::StaffManage,
            self::RolesManage => __('Setup'),
        };
    }
}
