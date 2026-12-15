import { Head, usePage } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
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
}: Props) {
    const { auth, currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();
    const locked = currentProperty?.status === 'pending_approval';
    const editable =
        !!currentProperty &&
        !locked &&
        !supportAccess &&
        canUpdate &&
        can('housekeeping.update');
    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Housekeeping" />
            <PageHeader
                title="Housekeeping"
                description={
                    <>
                        <DateText value={board.date} /> · {board.counts.total}{' '}
                        {board.counts.total === 1 ? 'room' : 'rooms'}
                    </>
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <RoomBoard
                key={currentProperty?.code}
                board={board}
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
