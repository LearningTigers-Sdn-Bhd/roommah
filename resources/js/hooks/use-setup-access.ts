import { usePage } from '@inertiajs/react';
import { usePermissions } from '@/hooks/use-permissions';

export function useSetupAccess(permission: App.Enums.Staff.PermissionEnum) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const locked = currentProperty?.status === 'pending_approval';
    const hasPermission = can(permission);
    const editable =
        Boolean(currentProperty) && !locked && !supportAccess && hasPermission;

    return {
        property: currentProperty,
        propertyCode: currentProperty?.code ?? '',
        locked,
        supportAccess: Boolean(supportAccess),
        hasPermission,
        editable,
    };
}
