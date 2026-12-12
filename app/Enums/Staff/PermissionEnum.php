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
    case GuestsView = 'guests.view';
    case GuestsManage = 'guests.manage';
    case GuestsBlacklist = 'guests.blacklist';
    case GuestsViewDocuments = 'guests.view-documents';
    case GuestsMerge = 'guests.merge';
    case GuestsAnonymize = 'guests.anonymize';
    case ReservationsView = 'reservations.view';
    case ReservationsManage = 'reservations.manage';
    case ReservationsChangePrice = 'reservations.change-price';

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
            self::GuestsView => __('View guests'),
            self::GuestsManage => __('Manage guests'),
            self::GuestsBlacklist => __('Blacklist guests'),
            self::GuestsViewDocuments => __('View and manage guest identity documents'),
            self::GuestsMerge => __('Merge duplicate guests'),
            self::GuestsAnonymize => __('Archive guests'),
            self::ReservationsView => __('View reservations'),
            self::ReservationsManage => __('Create and edit reservations'),
            self::ReservationsChangePrice => __('Change reservation prices'),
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
            self::GuestsView,
            self::GuestsManage,
            self::GuestsBlacklist,
            self::GuestsViewDocuments,
            self::GuestsMerge,
            self::GuestsAnonymize => __('Guests'),
            self::ReservationsView,
            self::ReservationsManage,
            self::ReservationsChangePrice => __('Reservations'),
        };
    }
}
