import type { ReactNode } from 'react';
import { usePermissions } from '@/hooks/use-permissions';
export function Can({
    permission,
    children,
    fallback = null,
}: {
    permission: App.Enums.Staff.PermissionEnum;
    children: ReactNode;
    fallback?: ReactNode;
}) {
    const { can } = usePermissions();
    return can(permission) ? children : fallback;
}
