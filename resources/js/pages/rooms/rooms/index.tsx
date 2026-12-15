import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { InventoryArchiveDialog } from '@/features/rooms/inventory-archive-dialog';
import { RoomBeds } from '@/features/rooms/room-beds';
import { RoomForm } from '@/features/rooms/room-form';
import { RoomPage } from '@/features/rooms/room-page';
import { RoomTable, type RoomInventory } from '@/features/rooms/room-table';
import { useRoomAccess } from '@/features/rooms/use-room-access';
import { index as roomTypes } from '@/routes/rooms/room-types';

type Room = App.Data.Rooms.RoomData;
type Dialog =
    | { mode: 'edit'; room?: Room }
    | { mode: 'archive' | 'beds'; room: Room };
type Props = RoomInventory & {
    canManage: boolean;
    bedPrefixes: Record<number, string>;
    bedLimit: number;
    generateLimit: number;
};

export default function Rooms({
    canManage,
    rooms,
    beds,
    groups,
    bedsOn,
    roomTypes: types,
}: Props) {
    const { property, manage, view } = useRoomAccess();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const close = () => setDialog(null);
    const editable = manage && canManage;
    const canCreate = types.some((type) => !type.archived);
    if (!property) return null;
    return (
        <RoomPage
            title="Rooms"
            description="Manage room numbers, groups and room types."
            actions={
                editable &&
                (canCreate ? (
                    <Button onClick={() => setDialog({ mode: 'edit' })}>
                        <Plus />
                        Create room
                    </Button>
                ) : (
                    view && (
                        <Button asChild>
                            <Link href={roomTypes(property)}>
                                Set up room types
                            </Link>
                        </Button>
                    )
                ))
            }
        >
            {editable && !canCreate && (
                <p role="status" className="text-sm text-muted-foreground">
                    Create or restore a room type before adding a room.
                </p>
            )}
            <RoomTable
                rooms={rooms}
                beds={beds}
                groups={groups}
                roomTypes={types}
                bedsOn={bedsOn}
                editable={editable}
                onEdit={(room) => setDialog({ mode: 'edit', room })}
                onArchive={(room) => setDialog({ mode: 'archive', room })}
                onBeds={(room) => setDialog({ mode: 'beds', room })}
            />
            {editable && dialog?.mode === 'edit' && (
                <RoomForm
                    property={property}
                    room={dialog.room}
                    groups={groups}
                    roomTypes={types}
                    hasBeds={beds.some(
                        (bed) => bed.room_id === dialog.room?.id,
                    )}
                    onClose={close}
                />
            )}
            {editable && dialog?.mode === 'archive' && (
                <InventoryArchiveDialog
                    property={property}
                    target={{ room: dialog.room }}
                    onClose={close}
                />
            )}
            {view && dialog?.mode === 'beds' && (
                <RoomBeds
                    property={property}
                    room={dialog.room}
                    beds={beds.filter((bed) => bed.room_id === dialog.room.id)}
                    editable={editable && bedsOn && !dialog.room.archived}
                    onClose={close}
                />
            )}
        </RoomPage>
    );
}
