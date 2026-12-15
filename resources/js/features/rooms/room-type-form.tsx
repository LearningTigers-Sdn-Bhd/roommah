import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { EnumOption } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { RoomFormDialog } from '@/features/rooms/room-form-dialog';
import { RoomTypeFields } from '@/features/rooms/room-type-fields';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { index, store, update } from '@/routes/rooms/room-types';

type RoomType = App.Data.Rooms.RoomTypeData;
export type RoomTypeOptions = {
    sellUnits: (EnumOption<App.Enums.Rooms.SellUnit> & {
        description: string;
    })[];
    bedsOn: boolean;
};
type Props = RoomTypeOptions & { property: string } & (
        | { roomType: RoomType; editable: boolean }
        | { roomType?: never; onClose: () => void }
    );
export type RoomTypeInput = Pick<
    RoomType,
    'sell_unit' | 'smoking_allowed' | 'pets_allowed'
> & {
    name: string;
    print_label: string;
    description: string;
    max_adults: string;
    max_children: string;
    base_occupancy: string;
};
function fields(type?: RoomType): RoomTypeInput {
    return {
        name: type?.name ?? '',
        print_label: type?.print_label ?? '',
        description: type?.description ?? '',
        sell_unit: type?.sell_unit ?? 'room',
        max_adults: String(type?.max_adults ?? 2),
        max_children: String(type?.max_children ?? 0),
        base_occupancy: String(type?.base_occupancy ?? 2),
        smoking_allowed: type?.smoking_allowed ?? false,
        pets_allowed: type?.pets_allowed ?? false,
    };
}
export function RoomTypeForm(props: Props) {
    const { roomType, property, sellUnits, bedsOn } = props;
    const [destination, setDestination] = useState<URL | null>(null);
    const leaving = useRef(false);
    const form = useRefusableForm(fields(roomType));
    useEffect(() => {
        if (!roomType || !form.isDirty) return;
        const stop = router.on('before', ({ detail: { visit } }) => {
            if (
                visit.method !== 'get' ||
                visit.prefetch ||
                visit.preserveState ||
                leaving.current
            )
                return;
            setDestination(visit.url);
            return false;
        });
        function warn(event: BeforeUnloadEvent) {
            event.preventDefault();
        }
        window.addEventListener('beforeunload', warn);
        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
        };
    }, [roomType, form.isDirty]);
    const controls = (
        <RoomTypeFields
            form={form}
            sellUnits={sellUnits.filter(
                (unit) =>
                    unit.value === 'room' ||
                    bedsOn ||
                    roomType?.sell_unit === unit.value,
            )}
            disabled={
                form.processing || ('editable' in props && !props.editable)
            }
        />
    );
    if ('onClose' in props)
        return (
            <RoomFormDialog
                title="Create room type"
                description="You can add photos and amenities after creating the room type."
                label="Create room type"
                form={form}
                onClose={props.onClose}
                onSave={() => form.send(store(property), props.onClose)}
            >
                {controls}
            </RoomFormDialog>
        );
    return (
        <form
            noValidate
            className="grid min-w-0 grid-cols-1 gap-6 rounded-xl border bg-background p-4 shadow-xs sm:p-6"
            onSubmit={(event) => {
                event.preventDefault();
                if (!props.editable) return;
                form.send(
                    update({ property, roomType: props.roomType }),
                    (page) => {
                        const saved = fields(page.props.roomType as RoomType);
                        form.setData(saved);
                        form.setDefaults(saved);
                    },
                );
            }}
        >
            {controls}
            <InputError role="alert" message={form.refusal} />
            {props.editable && (
                <SaveBar
                    processing={form.processing}
                    disabled={!form.isDirty}
                    onCancel={() => router.visit(index(property))}
                />
            )}
            <UnsavedChangesDialog
                open={!!destination}
                onOpenChange={(open) => {
                    if (!open) setDestination(null);
                }}
                onDiscard={() => {
                    if (!destination) return;
                    leaving.current = true;
                    router.visit(destination, {
                        onFinish: () => {
                            leaving.current = false;
                        },
                    });
                }}
            />
        </form>
    );
}
