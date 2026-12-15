import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { InventoryArchiveDialog } from '@/features/rooms/inventory-archive-dialog';
import { RoomPage } from '@/features/rooms/room-page';
import {
    RoomTypeForm,
    type RoomTypeOptions,
} from '@/features/rooms/room-type-form';
import { RoomTypeTable } from '@/features/rooms/room-type-table';
import { useRoomAccess } from '@/features/rooms/use-room-access';

type RoomType = App.Data.Rooms.RoomTypeData;
export default function RoomTypes({
    roomTypes,
    sellUnits,
    bedsOn,
    canManage,
}: RoomTypeOptions & { roomTypes: RoomType[]; canManage: boolean }) {
    const { property, manage, view } = useRoomAccess();
    const [dialog, setDialog] = useState<'create' | RoomType | null>(null);
    const editable = manage && canManage;
    if (!property) return null;
    return (
        <RoomPage
            title="Room types"
            description="Set how rooms are sold, how many guests they fit and what they offer."
            actions={
                editable && (
                    <Button onClick={() => setDialog('create')}>
                        <Plus />
                        Create room type
                    </Button>
                )
            }
        >
            <RoomTypeTable
                property={property}
                roomTypes={roomTypes}
                sellUnits={sellUnits}
                editable={editable}
                view={view}
                onArchive={setDialog}
            />
            {editable &&
                dialog &&
                (dialog === 'create' ? (
                    <RoomTypeForm
                        property={property}
                        sellUnits={sellUnits}
                        bedsOn={bedsOn}
                        onClose={() => setDialog(null)}
                    />
                ) : (
                    <InventoryArchiveDialog
                        property={property}
                        target={{ roomType: dialog }}
                        onClose={() => setDialog(null)}
                    />
                ))}
        </RoomPage>
    );
}
