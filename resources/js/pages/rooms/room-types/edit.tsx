import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { RoomPage } from '@/features/rooms/room-page';
import { RoomTypeAmenities } from '@/features/rooms/room-type-amenities';
import {
    RoomTypeForm,
    type RoomTypeOptions,
} from '@/features/rooms/room-type-form';
import {
    RoomTypePhotos,
    type PhotoProps,
} from '@/features/rooms/room-type-photos';
import { useRoomAccess } from '@/features/rooms/use-room-access';
import { index } from '@/routes/rooms/room-types';

type Props = RoomTypeOptions &
    PhotoProps & {
        roomType: App.Data.Rooms.RoomTypeData;
        canManage: boolean;
        amenities: App.Data.Platform.AmenityPickerData;
    };
export default function EditRoomType({
    roomType,
    photos,
    photoLimit,
    photoMaxKb,
    amenities,
    sellUnits,
    bedsOn,
    canManage,
}: Props) {
    const { property, view, manage } = useRoomAccess();
    if (!property) return null;
    const editable = canManage && manage && !roomType.archived;
    return (
        <RoomPage
            title={editable ? 'Edit room type' : 'Room type'}
            description={
                <span className="wrap-anywhere">
                    {roomType.name}{' '}
                    {roomType.archived && <StatusBadge>Archived</StatusBadge>}
                </span>
            }
            actions={
                view && (
                    <Button asChild variant="outline">
                        <Link href={index(property)}>
                            <ArrowLeft />
                            Room types
                        </Link>
                    </Button>
                )
            }
        >
            <div className="grid min-w-0 grid-cols-1 items-start gap-6 xl:grid-cols-2">
                <RoomTypeForm
                    property={property}
                    roomType={roomType}
                    sellUnits={sellUnits}
                    bedsOn={bedsOn}
                    editable={editable}
                />
                <div className="grid min-w-0 grid-cols-1 gap-6">
                    <RoomTypePhotos
                        property={property}
                        roomType={roomType.id}
                        photos={photos}
                        photoLimit={photoLimit}
                        photoMaxKb={photoMaxKb}
                        editable={editable}
                    />
                    <RoomTypeAmenities
                        property={property}
                        roomType={roomType.id}
                        amenities={amenities}
                        editable={editable}
                    />
                </div>
            </div>
        </RoomPage>
    );
}
