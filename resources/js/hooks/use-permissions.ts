import { usePage } from '@inertiajs/react';
export function usePermissions() {
    const { propertyPermissions } = usePage().props;
    return {
        can: (permission: App.Enums.Staff.PermissionEnum) =>
            propertyPermissions?.permissions.includes(permission) ?? false,
    };
}
