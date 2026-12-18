import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { type Move } from '@/features/front-desk/move-stay';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetDescription,
} from '@/components/ui/sheet';
import { show, folio } from '@/routes/reservations';
import type { StayViewStay } from '@/features/front-desk/front-desk-types';
import { type BoardProps } from '@/features/front-desk/board';
export function StaySheet({
    stay,
    setStay,
    props,
    property,
    canPlan,
    setMove,
}: {
    stay: StayViewStay | null;
    setStay: (s: StayViewStay | null) => void;
    props: BoardProps;
    property: string;
    canPlan: boolean;
    setMove: (m: Move) => void;
}) {
    const perm = props.permissions;
    return (
        <Sheet
            open={!!stay}
            onOpenChange={(v) => {
                if (!v) setStay(null);
            }}
        >
            <SheetContent>
                {stay && (
                    <>
                        <SheetHeader>
                            <SheetTitle>
                                {stay.guest_name ?? stay.reference}
                            </SheetTitle>
                            <SheetDescription>
                                {stay.reference} ·{' '}
                                {stay.status.replaceAll('_', ' ')}
                            </SheetDescription>
                        </SheetHeader>
                        <div className="grid gap-4 px-5 text-sm">
                            <p>
                                <DateText value={stay.arrival_date} /> →{' '}
                                <DateText value={stay.departure_date} />
                            </p>
                            <p>
                                {stay.adults} adults · {stay.children} children
                            </p>
                            {stay.balance_due && <p>Balance due</p>}
                            {canPlan &&
                                perm.can_manage_reservations &&
                                stay.status === 'confirmed' &&
                                stay.can_drag &&
                                props.rooms.some(
                                    (r) => r.room_type_id === stay.room_type_id,
                                ) && (
                                    <Button
                                        variant="outline"
                                        onClick={() => {
                                            const room =
                                                props.rooms.find(
                                                    (r) =>
                                                        r.row_key ===
                                                        stay.segments[0]
                                                            ?.row_key,
                                                ) ??
                                                props.rooms.find(
                                                    (r) =>
                                                        r.room_type_id ===
                                                        stay.room_type_id,
                                                );
                                            if (room) {
                                                setStay(null);
                                                setMove({
                                                    stay,
                                                    room,
                                                    arrival: stay.arrival_date,
                                                });
                                            }
                                        }}
                                    >
                                        Move stay
                                    </Button>
                                )}
                            {perm.can_view_reservations && (
                                <Button asChild>
                                    <Link
                                        href={show({
                                            property,
                                            reservation: stay.reservation_id,
                                        })}
                                    >
                                        Open reservation
                                    </Link>
                                </Button>
                            )}
                            {perm.can_view_folio && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={folio({
                                            property,
                                            reservation: stay.reservation_id,
                                        })}
                                    >
                                        View folio
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
