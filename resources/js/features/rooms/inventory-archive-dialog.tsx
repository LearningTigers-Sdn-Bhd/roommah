import { RoomConfirmation } from '@/features/rooms/room-confirmation';
import {
    archive as archiveType,
    restore as restoreType,
} from '@/routes/rooms/room-types';
import {
    archive as archiveRoom,
    restore as restoreRoom,
} from '@/routes/rooms/rooms';
import {
    archive as archiveBed,
    restore as restoreBed,
} from '@/routes/rooms/rooms/beds';

type Target =
    | { roomType: App.Data.Rooms.RoomTypeData }
    | { room: App.Data.Rooms.RoomData; bed?: App.Data.Rooms.BedData };
function details(property: string, target: Target) {
    if ('roomType' in target) {
        const { roomType } = target;
        return {
            archived: roomType.archived,
            name: roomType.name,
            kind: 'room type',
            impact: 'Existing rooms keep this type. It will no longer be available for new rooms.',
            route: (roomType.archived ? restoreType : archiveType)({
                property,
                roomType,
            }),
        };
    }
    const { room, bed } = target;
    if (bed)
        return {
            archived: bed.archived,
            name: 'bed ' + bed.label + ' in room ' + room.number,
            kind: 'bed',
            impact: 'This ends all current and upcoming blocks for this bed. Restoring the bed will not reopen them.',
            route: (bed.archived ? restoreBed : archiveBed)({
                property,
                room,
                bed,
            }),
        };
    return {
        archived: room.archived,
        name: 'room ' + room.number,
        kind: 'room',
        impact: 'This ends all current and upcoming blocks for the room and its beds. Restoring the room will not reopen them.',
        route: (room.archived ? restoreRoom : archiveRoom)({ property, room }),
    };
}
export function InventoryArchiveDialog({
    property,
    target,
    onClose,
}: {
    property: string;
    target: Target;
    onClose: () => void;
}) {
    const { archived, name, kind, impact, route } = details(property, target);
    const action = archived ? 'Restore ' : 'Archive ';
    return (
        <RoomConfirmation
            title={action + name + '?'}
            description={
                archived ? 'This makes the ' + kind + ' active again.' : impact
            }
            label={action + kind}
            route={route}
            destructive={!archived}
            onClose={onClose}
        />
    );
}
