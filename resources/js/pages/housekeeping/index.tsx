import { Head, usePage } from '@inertiajs/react';
import {
    RoomBoard,
    type HousekeepingBoard,
} from '@/features/housekeeping/room-board';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    board: HousekeepingBoard;
    staff: { id: number; name: string }[];
    canUpdate: boolean;
    canInspect: boolean;
    canEditTimes: boolean;
};

export default function Housekeeping({
    board,
    staff,
    canUpdate,
    canInspect,
    canEditTimes,
}: Props) {
    const { auth, currentProperty } = usePage().props;
    const { can } = usePermissions();
    const locked = currentProperty?.status === 'pending_approval';
    const editable =
        !!currentProperty && !locked && canUpdate && can('housekeeping.update');
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-4 px-4 py-6 sm:p-8">
            <Head title="Housekeeping" />
            <RoomBoard
                key={currentProperty?.code}
                board={board}
                locked={locked}
                property={currentProperty?.code ?? ''}
                canEdit={
                    !!currentProperty &&
                    !locked &&
                    canEditTimes &&
                    can('housekeeping.edit-times')
                }
                staff={staff.map(({ id, name }) => ({
                    value: String(id),
                    label: id === auth.user?.id ? name + ' (you)' : name,
                }))}
                access={
                    editable
                        ? {
                              property: currentProperty.code,
                              canInspect:
                                  canInspect && can('housekeeping.inspect'),
                          }
                        : null
                }
            />
        </div>
    );
}
