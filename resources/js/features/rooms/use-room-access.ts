import { usePage } from '@inertiajs/react';
import { usePermissions } from '@/hooks/use-permissions';

export function useRoomAccess() {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const locked = currentProperty?.status === 'pending_approval';
    const writable = !!currentProperty && !locked && !supportAccess;
    return {
        property: currentProperty?.code,
        locked,
        view: can('rooms.view'),
        manage: writable && can('rooms.manage'),
        block: writable && can('rooms.block'),
    };
}
